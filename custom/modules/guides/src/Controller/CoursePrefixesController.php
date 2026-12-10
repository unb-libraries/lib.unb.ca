<?php

namespace Drupal\guides\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Serialization\Json;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Link;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists course prefixes / course links and the guides they link to from D2L.
 */
class CoursePrefixesController extends ControllerBase {

  /**
   * Reserves' list of the course prefixes in use.
   */
  const PREFIXES_URL = 'https://reserves.lib.unb.ca/api/prefixes';

  /**
   * Cache ID for the prefixes fetched from Reserves.
   */
  const PREFIXES_CID = 'guides:course_prefixes';

  /**
   * How long to keep the fetched prefixes, in seconds.
   */
  const PREFIXES_MAX_AGE = 3600;

  /**
   * The HTTP client.
   *
   * @var \GuzzleHttp\ClientInterface
   */
  protected $httpClient;

  /**
   * The time service.
   *
   * @var \Drupal\Component\Datetime\TimeInterface
   */
  protected $time;

  /**
   * Constructs a new CoursePrefixesController.
   *
   * @param \GuzzleHttp\ClientInterface $http_client
   *   The HTTP client.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   */
  public function __construct(ClientInterface $http_client, TimeInterface $time) {
    $this->httpClient = $http_client;
    $this->time = $time;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('http_client'),
      $container->get('datetime.time'),
    );
  }

  /**
   * Fields that must be empty for a course link to be a prefix-only link.
   */
  const NON_PREFIX_FIELDS = [
    'course_number',
    'year',
    'term',
    'campus',
    'section',
    'exact_name',
  ];

  /**
   * Build the "Current Course Prefixes" page.
   */
  public function list() {
    $courseLinkStorage = $this->entityTypeManager()->getStorage('course_link');

    // Prefix-only course links on published guides: the same set the D2L
    // redirect falls back to (see CourseLinkController::findLmsMatch()).
    $query = $courseLinkStorage->getQuery()->accessCheck(FALSE)
      ->exists('prefix')
      ->condition('guide.entity.status', 1)
      ->sort('id');
    foreach (self::NON_PREFIX_FIELDS as $field) {
      $query->notExists($field);
    }
    $courseLinks = $courseLinkStorage->loadMultiple($query->execute());

    // Group guides by prefix. Sorted by ID so the first guide listed for a
    // prefix is the one the D2L redirect will choose.
    $matched = [];
    foreach ($courseLinks as $courseLink) {
      $guide = $courseLink->guide->entity;
      if (!$guide) {
        continue;
      }
      $prefix = strtoupper(trim($courseLink->prefix->value));
      $matched[$prefix][$guide->id()] = $guide;
    }

    $rows = [];
    $matchedPrefixes = array_keys($matched);
    sort($matchedPrefixes, SORT_STRING);
    foreach ($matchedPrefixes as $prefix) {
      foreach ($matched[$prefix] as $guide) {
        $url = $guide->toUrl('canonical', ['absolute' => TRUE]);
        $rows[] = [
          $prefix,
          $guide->label(),
          Link::fromTextAndUrl($url->toString(), $url),
        ];
      }
    }

    $unmatched = array_diff($this->getKnownPrefixes(), $matchedPrefixes);
    sort($unmatched, SORT_STRING);

    $build['description'] = [
      '#markup' => '<p>' . $this->t('In the UNB Libraries D2L widget, the following course <strong>prefixes</strong> (e.g., HIST) will link to the following Guides when there are no existing course guides.') . '</p>'
      . '<p>' . $this->t('Multiple prefixes (e.g., ENR, ENVM, ENVS and FOR) may link to the same default guide, but a prefix can link to only one guide at a time.') . '</p>',
    ];

    $build['filter'] = $this->buildFilter();

    $build['matched'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Prefix'),
        $this->t('Guide'),
        $this->t('Link'),
      ],
      '#rows' => $rows,
      '#attributes' => ['class' => ['course-prefixes-filterable']],
      '#empty' => $this->t('No guides are linked to a course prefix.'),
    ];

    $build['unmatched_heading'] = [
      '#markup' => '<h2>' . $this->t('Prefixes without a guide') . '</h2>',
    ];

    $build['unmatched'] = [
      '#theme' => 'item_list',
      '#items' => $unmatched,
      '#attributes' => ['class' => ['course-prefixes-unmatched', 'course-prefixes-filterable']],
      '#empty' => $this->t('Every known course prefix has a guide.'),
    ];

    $build['#attached']['library'][] = 'guides/course-prefixes';

    $build['#cache'] = [
      'tags' => [
        'course_link_list',
        'guide_list',
      ],
      // The known prefixes come from Reserves.
      'max-age' => self::PREFIXES_MAX_AGE,
    ];

    return $build;
  }

  /**
   * Build the "Course Linking" page: all links that are not prefix-only.
   */
  public function courseLinks() {
    $courseLinkStorage = $this->entityTypeManager()->getStorage('course_link');

    $query = $courseLinkStorage->getQuery()->accessCheck(FALSE)
      ->condition('guide.entity.status', 1)
      ->sort('prefix')
      ->sort('course_number')
      ->sort('year')
      ->sort('term')
      ->sort('campus')
      ->sort('section')
      ->sort('exact_name')
      ->sort('id');
    $nonPrefix = $query->orConditionGroup();
    foreach (self::NON_PREFIX_FIELDS as $field) {
      $nonPrefix->exists($field);
    }
    $query->condition($nonPrefix);
    $courseLinks = $courseLinkStorage->loadMultiple($query->execute());

    $rows = [];
    foreach ($courseLinks as $courseLink) {
      $guide = $courseLink->guide->entity;
      if (!$guide) {
        continue;
      }
      $url = $guide->toUrl('canonical', ['absolute' => TRUE]);
      $rows[] = [
        $courseLink->prefix->value,
        $courseLink->course_number->value,
        $courseLink->year->value,
        $courseLink->term->value,
        $courseLink->campus->value,
        $courseLink->section->value,
        $courseLink->exact_name->value,
        $guide->label(),
        Link::fromTextAndUrl($url->toString(), $url),
      ];
    }

    $build['description'] = [
      '#markup' => '<p>' . $this->t('Course links on published guides that target specific courses (course number, year, term, campus, section or exact D2L name), rather than a whole prefix.') . '</p>',
    ];

    $build['filter'] = $this->buildFilter();

    $build['links'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Prefix'),
        $this->t('Course Number'),
        $this->t('Year'),
        $this->t('Term'),
        $this->t('Campus'),
        $this->t('Section'),
        $this->t('Exact Name'),
        $this->t('Guide'),
        $this->t('Link'),
      ],
      '#rows' => $rows,
      '#attributes' => ['class' => ['course-prefixes-filterable']],
      '#empty' => $this->t('No guides are linked to specific courses.'),
    ];

    $build['#attached']['library'][] = 'guides/course-prefixes';

    $build['#cache'] = [
      'tags' => [
        'course_link_list',
        'guide_list',
      ],
    ];

    return $build;
  }

  /**
   * Text box that filters the rows of the page's tables and lists.
   *
   * @return array
   *   A render array.
   */
  protected function buildFilter() {
    return [
      '#type' => 'search',
      '#title' => $this->t('Filter'),
      '#description' => $this->t('Show only rows containing this text, e.g. a prefix or guide name.'),
      '#attributes' => [
        'class' => ['course-prefixes-filter'],
        'autocomplete' => 'off',
      ],
    ];
  }

  /**
   * Course prefixes in use: Reserves' list, or the module's copy if it fails.
   *
   * Reserves lists the prefixes of the sections in its active semesters. The
   * list is cached for an hour; data/course_prefixes.txt is the fallback when
   * Reserves can't be reached or answers with something that isn't a list.
   *
   * @return string[]
   *   List of prefixes.
   */
  protected function getKnownPrefixes() {
    if ($cached = $this->cache()->get(self::PREFIXES_CID)) {
      return $cached->data;
    }

    $prefixes = $this->fetchPrefixes();
    if ($prefixes === NULL) {
      return $this->getFilePrefixes();
    }

    $this->cache()->set(self::PREFIXES_CID, $prefixes, $this->time->getRequestTime() + self::PREFIXES_MAX_AGE);
    return $prefixes;
  }

  /**
   * Fetch the course prefixes from Reserves.
   *
   * @return string[]|null
   *   List of prefixes, or NULL if the request failed or the answer was empty
   *   or not a list of strings.
   */
  protected function fetchPrefixes() {
    try {
      $response = $this->httpClient->request('GET', static::PREFIXES_URL, [
        'headers' => ['Accept' => 'application/json'],
        'timeout' => 10,
      ]);
      $json = Json::decode((string) $response->getBody());
    }
    catch (GuzzleException $e) {
      $this->getLogger('guides')->error('Fetching course prefixes from Reserves failed: @message', ['@message' => $e->getMessage()]);
      return NULL;
    }

    if (!is_array($json) || !array_is_list($json) || empty($json) || array_filter($json, fn($prefix) => !is_string($prefix))) {
      $this->getLogger('guides')->error('Reserves returned an unexpected list of course prefixes.');
      return NULL;
    }

    return $this->normalizePrefixes($json);
  }

  /**
   * Course prefixes from the module's copy, data/course_prefixes.txt.
   *
   * @return string[]
   *   List of prefixes.
   */
  protected function getFilePrefixes() {
    $file = $this->moduleHandler()->getModule('guides')->getPath() . '/data/course_prefixes.txt';
    if (!is_readable($file)) {
      return [];
    }

    return $this->normalizePrefixes(file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
  }

  /**
   * Upper-case, trim and de-duplicate prefixes, dropping blank ones.
   *
   * @param string[] $prefixes
   *   The prefixes.
   *
   * @return string[]
   *   The cleaned prefixes.
   */
  protected function normalizePrefixes(array $prefixes) {
    return array_values(array_unique(array_filter(array_map(
      fn($prefix) => strtoupper(trim($prefix)),
      $prefixes
    ))));
  }

}

<?php

namespace Drupal\guides\Plugin\Filter;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\eresources\LocalResult;
use Drupal\filter\FilterProcessResult;
use Drupal\filter\Plugin\FilterBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a filter to convert eresources tags to resource lists.
 *
 * @Filter(
 *   id = "filter_guides_ckeditor_eresources",
 *   title = @Translation("Convert eresources tags to resource lists"),
 *   type = Drupal\filter\Plugin\FilterInterface::TYPE_TRANSFORM_REVERSIBLE
 * )
 */
class FilterCKEditorEresources extends FilterBase implements ContainerFactoryPluginInterface {

  /**
   * The renderer.
   *
   * @var \Drupal\Core\Render\RendererInterface
   */
  protected $renderer;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Class constructor.
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, RendererInterface $renderer, EntityTypeManagerInterface $entity_type_manager) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->renderer = $renderer;
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('renderer'),
      $container->get('entity_type.manager')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function settingsForm(array $form, FormStateInterface $form_state) {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function process($text, $langcode) {
    $result = new FilterProcessResult($text);

    if (strpos($text, '<eresources') !== FALSE) {
      $document = Html::load($text);
      $xpath = new \DOMXPath($document);

      foreach ($xpath->query('//eresources') as $node) {
        $ids = $node->getAttribute('ids');
        if (empty($ids)) {
          $info = $document->createElement('div');
          $info->appendChild($document->createTextNode('e-Resources List: No resources selected.'));
          $node->parentNode->replaceChild($info, $node);
        }
        else {
          $ids = array_values(array_filter(array_map('trim', explode(',', $ids)), 'strlen'));

          // The rendered list depends on each referenced record, whatever its
          // current status: a cancelled or unpublished record that comes back
          // must make the list show it again.
          $result->addCacheTags(array_map(function ($id) {
            return 'eresources_record:' . $id;
          }, $ids));

          // Load the records directly rather than through Solr, so the list
          // matches the records as soon as they are saved.
          $records = array_filter(
            $this->entityTypeManager->getStorage('eresources_record')->loadMultiple($ids),
            fn($record) => $record->get('status')->value && $record->get('license_status')->value !== 'C'
          );

          if (!empty($records)) {
            $options = [];

            $keyresources = $node->getAttribute('keyresources');
            $options['keyresources'] = (is_numeric($keyresources) ? $keyresources : 999);
            $options['headings'] = $node->getAttribute('noheadings') ? FALSE : TRUE;

            // loadMultiple() keeps the order of the ids in the tag.
            $resources = array_values(LocalResult::fromRecords($records));

            $listHtml = HTML::load($this->buildResourceList($resources, $options));
            $list = $document->importNode($listHtml->documentElement, TRUE);

            $node->parentNode->replaceChild($list, $node);
          }
          else {
            // Nothing to show: drop the tag rather than leave it in the page.
            $node->parentNode->removeChild($node);
          }
        }
      }

      $text = Html::serialize($document);

      $result->setProcessedText($text);
    }

    return $result;
  }

  /**
   * Build an HTML list of e-Resource info.
   *
   * @param array $resources
   *   Array of e-Resources records.
   * @param array $options
   *   Array of options for rendering the list.
   *
   * @return string
   *   Rendered HTML.
   */
  protected function buildResourceList(array $resources, array $options) {
    $render = [
      '#theme' => 'ckeditor-eresources',
      '#resources' => $resources,
      '#options' => $options,
    ];
    return $this->renderer->render($render);
  }

  /**
   * {@inheritdoc}
   */
  public function tips($long = FALSE) {
    return $this->t('e-Resources tags are converted to HTML.');
  }

}

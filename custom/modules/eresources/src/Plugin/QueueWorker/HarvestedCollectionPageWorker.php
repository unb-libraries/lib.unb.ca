<?php

namespace Drupal\eresources\Plugin\QueueWorker;

use Drupal\Core\Database\Connection;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\Site\Settings;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;
use Drupal\oclc_api\Oclc\OclcAuthorizationInterface;
use Drupal\oclc_api\Plugin\oclc\OclcApiManagerInterface;
use Drupal\oclc_api\Plugin\oclc\OclcPluginManagerTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * HarvestedCollectionPageWorker synchronize entries from a KB collection page.
 *
 * @QueueWorker(
 *   id = "eresources_harvested_collection_page",
 *   title = @Translation("eResources Harvested Collection Page"),
 *   cron = {
 *     "time" = 15
 *   }
 * )
 */
class HarvestedCollectionPageWorker extends QueueWorkerBase implements ContainerFactoryPluginInterface {

  use OclcPluginManagerTrait;

  /**
   * An OCLC authorizer for the KB API.
   *
   * @var \Drupal\oclc_api\Oclc\OclcAuthorizationInterface
   */
  protected $oclcKbAuthorization;

  /**
   * An OCLC authorizer for the WC Search V2 API.
   *
   * @var \Drupal\oclc_api\Oclc\OclcAuthorizationInterface
   */
  protected $oclcWorldCatSearchAuthorization;

  /**
   * The database connection.
   *
   * @var \Drupal\Core\Database\Connection
   */
  protected $database;

  /**
   * Class constructor.
   */
  public function __construct(array $configuration, string $plugin_id, $plugin_definition, OclcApiManagerInterface $oclc_api_manager, OclcAuthorizationInterface $oclc_kb_authorizer, OclcAuthorizationInterface $oclc_worldcat_search_authorizer, Connection $database) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->database = $database;

    $this->oclcApiManager = $oclc_api_manager;
    $this->oclcKbAuthorization = $oclc_kb_authorizer;
    $this->oclcWorldCatSearchAuthorization = $oclc_worldcat_search_authorizer;
  }

  /**
   * {@inheritDoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $oclc_api_manager = $container->get('plugin.manager.oclc_api');
    $oclc_authorizer = $container->get('oclc_authorizer.worldcat_knowledge_base');
    $oclc_worldcat_search_authorizer = $container->get('oclc_authorizer.worldcat_search_v2');
    return new static($configuration, $plugin_id, $plugin_definition, $oclc_api_manager, $oclc_authorizer, $oclc_worldcat_search_authorizer, $container->get('database'));
  }

  /**
   * {@inheritDoc}
   */
  public function processItem($data) {
    // Harvesting only runs where enabled in settings.php (prod).
    if (!Settings::get('eresources_harvest_enabled', FALSE)) {
      return;
    }

    $collection_id = $data['#collection_id'];
    unset($data['#collection_id']);

    $now = new DrupalDateTime();
    $collection = \Drupal::entityTypeManager()->getStorage('eresources_harvested_collection')->load($collection_id);
    $collection->set('last_sync', $now->format(DateTimeItemInterface::DATETIME_STORAGE_FORMAT));
    $collection->save();

    $storage = \Drupal::entityTypeManager()->getStorage('eresources_record');

    $api = $this->oclcApi('worldcat_knowledge_base_v2', ['authorization' => $this->oclcKbAuthorization]);
    $result = $api->get('search-entries', $data);

    if (!empty($result->entries)) {
      foreach ($result->entries as $entry) {
        if (!property_exists($entry, 'kb:entry_uid')) {
          continue;
        }

        $kb_fields = [
          'title', 'kb:entry_uid', 'kb:oclcnum', 'kb:coverage', 'kb:publisher',
          'kb:isbn', 'kb:issn', 'kb:eissn', 'kb:coverage_notes', 'kb:collection_user_notes', 'kb:location',
          'kb:author',
        ];

        $fields = [
          'status' => TRUE,
          'collection_id' => $collection_id,
        ];

        foreach ($kb_fields as $key) {
          $local = str_replace('kb:', '', $key);
          $fields[$local] = $entry->{$key} ?? NULL;

          // Clean up publisher data.
          if ($key == 'kb:publisher') {
            $fields[$local] = preg_replace('/[,\s]+$/', '', $fields[$local]);
          }
        };

        // The KB field name differs from the local field name.
        $fields['coverageenum'] = $entry->{'kb:coverage_enum'} ?? NULL;

        foreach ($entry->links as $link) {
          if ($link->rel == 'via') {
            $fields['url'] = $link->href;
            break;
          }
        }

        // Add or update record. Only save when something changed: a save
        // invalidates every cached page showing the record (guides, category
        // pages) and re-indexes it in Solr.
        $query = $storage->getQuery()->accessCheck(TRUE);
        $ids = $query->condition('entry_uid', $entry->{'kb:entry_uid'})->execute();
        if (!empty($ids)) {
          $entity = $storage->load(reset($ids));
          $oclcnumChanged = !$this->isSameValue($entity, 'oclcnum', $fields['oclcnum']);
          $changed = FALSE;
          foreach ($fields as $key => $value) {
            if (!$this->isSameValue($entity, $key, $value)) {
              $entity->set($key, $value);
              $changed = TRUE;
            }
          }
        }
        else {
          $fields['kb_data_type'] = $collection->getKbDataType();
          $entity = $storage->create($fields);
          $oclcnumChanged = TRUE;
          $changed = TRUE;
        }

        if ($this->updateOclcMetadata($entity, $oclcnumChanged)) {
          $changed = TRUE;
        }

        if ($changed) {
          $entity->set('changed', $now->getTimestamp());
          $entity->set('last_harvested', $now->getTimestamp());
          $entity->save();
        }
        else {
          // Record that the entry is still in the KB without a full save.
          $this->database->update('eresources_record')
            ->fields(['last_harvested' => $now->getTimestamp()])
            ->condition('id', $entity->id())
            ->execute();
          $storage->resetCache([$entity->id()]);
        }
      }
    }
  }

  /**
   * Whether a record's field already holds a harvested value.
   *
   * @param \Drupal\Core\Entity\FieldableEntityInterface $entity
   *   The record.
   * @param string $field
   *   The field name.
   * @param mixed $value
   *   The harvested value.
   *
   * @return bool
   *   TRUE if the stored value is the same.
   */
  private function isSameValue($entity, $field, $value) {
    if (is_bool($value)) {
      $value = (int) $value;
    }
    return $entity->get($field)->getString() === (string) ($value ?? '');
  }

  /**
   * Pull extra metadata from OCLC APIs, without saving the record.
   *
   * Only fetched when the record has no description yet or its OCN changed.
   *
   * @return bool
   *   TRUE if the record was changed.
   */
  private function updateOclcMetadata($entity, $oclcnumChanged) {
    if (empty($entity->oclcnum->getString())) {
      return FALSE;
    }
    if (!$oclcnumChanged && !$entity->get('oclc_description')->isEmpty()) {
      return FALSE;
    }

    $searchApi = $this->oclcApi('worldcat_search_v2', ['authorization' => $this->oclcWorldCatSearchAuthorization]);
    $result = $searchApi->get('get-bibliographic-resource', ['oclcNumber' => $entity->oclcnum->getString()]);
    if ($result && isset($result->description->summaries[0]->text)) {
      $text = strip_tags($result->description->summaries[0]->text);
      if (!preg_match('/[\?\!\.]$/', $text)) {
        $text .= '.';
      }
      if ($entity->get('oclc_description')->value !== $text) {
        $entity->set(
          'oclc_description',
          [
            'value' => $text,
            'format' => 'plain_text',
          ]
        );
        return TRUE;
      }
    }

    return FALSE;
  }

}

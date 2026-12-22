<?php

namespace Drupal\eresources;

use Drupal\eresources\Entity\Record;

/**
 * Local result item.
 *
 * Wraps either a search_api result item from the "eresources" index or an
 * eresources_record entity, so lists can be built from Solr results or
 * straight from loaded records.
 */
class LocalResult extends ResultBase implements ResultInterface {

  /**
   * Index field names that differ from the record's field names.
   *
   * @var string[]
   */
  protected const RECORD_FIELDS = [
    'collection_name' => 'collection_id',
    'title_browse' => 'title',
    'metadata_oclc_description' => 'oclc_description',
  ];

  /**
   * Wraps loaded records.
   *
   * @param \Drupal\eresources\Entity\Record[] $records
   *   The records.
   *
   * @return static[]
   *   Results, in the same order and with the same keys.
   */
  public static function fromRecords(array $records) {
    return array_map(fn(Record $record) => new static($record), $records);
  }

  /**
   * {@inheritDoc}
   */
  public function getResultType() {
    return 'local';
  }

  /**
   * {@inheritDoc}
   */
  public function getTitle() {
    return $this->getFirstValue('title');
  }

  /**
   * {@inheritDoc}
   */
  public function getCollectionName() {
    return $this->getFirstValue('collection_name');
  }

  /**
   * {@inheritDoc}
   */
  public function getOclcNum() {
    return $this->getFirstValue('oclcnum');
  }

  /**
   * {@inheritDoc}
   */
  public function getIsbn() {
    return $this->getFirstValue('isbn');
  }

  /**
   * {@inheritDoc}
   */
  public function getIssn() {
    return $this->getFirstValue('issn');
  }

  /**
   * {@inheritDoc}
   */
  public function getEissn() {
    return $this->getFirstValue('eissn');
  }

  /**
   * {@inheritDoc}
   */
  public function getViaUrl() {
    return $this->getFirstValue('url');
  }

  /**
   * {@inheritDoc}
   */
  public function getAuthor() {
    return $this->getFirstValue('author');
  }

  /**
   * {@inheritDoc}
   */
  public function getPublisher() {
    return $this->getFirstValue('publisher');
  }

  /**
   * {@inheritDoc}
   */
  public function getCoverage() {
    return $this->getFirstValue('coverage');
  }

  /**
   * {@inheritDoc}
   */
  public function getCoverageEnum() {
    return $this->getFirstValue('coverageenum');
  }

  /**
   * {@inheritDoc}
   */
  public function getCoverageNotes() {
    return $this->getFirstValue('coverage_notes');
  }

  /**
   * {@inheritDoc}
   */
  public function getCollectionUserNotes() {
    return $this->getFirstValue('collection_user_notes');
  }

  /**
   * {@inheritDoc}
   */
  public function getLocation() {
    return $this->getFirstValue('location');
  }

  /**
   * {@inheritDoc}
   */
  public function getLinkedCollections() {
    return $this->getFirstValue('linked_collections');
  }

  /**
   * {@inheritDoc}
   */
  public function getDebug() {
    $debug = '<p class="h4">KB Record Fields</p>';
    $debug .= '<ul class="mb-2">';

    $f = [
      'entry_uid', 'title', 'collection_name', 'oclcnum', 'isbn', 'issn',
      'eissn', 'url', 'author', 'publisher', 'coverage', 'coverageenum',
      'coverage_notes', 'collection_user_notes', 'location', 'linked_collections',
    ];
    foreach ($f as $k) {
      $class = '';
      if ($k == 'url') {
        $class = ' class="text-break"';
      }
      $debug .= "<li{$class}><b>{$k}:</b> " . htmlspecialchars($this->getFirstValue($k) ?? '') . '</li>';
    }
    $debug .= "<li><b>*kb_data_type:</b> " . htmlspecialchars($this->getFirstValue('kb_data_type') ?? '') . '</li>';

    $debug .= '</ul>';
    $debug .= '<p>*Locally maintained data</p>';
    $debug .= '<p class="h4">Local Metadata</p>';
    $debug .= '<ul class="mb-2">';

    $f = [
      'alternate_title', 'date_coverage', 'subscription_start_date',
      'subscription_end_date', 'description', 'access_information',
      'license_status', 'is_collection',
    ];
    foreach ($f as $k) {
      $value = htmlspecialchars($this->getMetadataField($k, 'local') ?? '');
      if (!empty($value)
        && in_array($k, ['subscription_start_date', 'subscription_end_date'])) {
        $value = date('Y-m-d H:i:s', (int) $value);
      }
      $debug .= "<li><b>{$k}:</b> " . $value . '</li>';
    }

    $debug .= '</ul>';
    $debug .= '<p class="h4">OCLC Metadata</p>';
    $debug .= '<ul class="mb-2">';

    $f = ['description'];
    foreach ($f as $k) {
      $debug .= "<li><b>{$k}:</b> " . htmlspecialchars($this->getMetadataField($k, 'oclc') ?? '') . '</li>';
    }

    $debug .= '</ul>';

    return $debug;
  }

  /**
   * Returns the database ID of the record.
   */
  public function getId() {
    return (int) $this->getFirstValue('id');
  }

  /**
   * Returns the KB data type of the record.
   */
  public function getKbDataType() {
    return $this->getFirstValue('kb_data_type');
  }

  /**
   * Returns the is_local status.
   */
  public function getIsLocalRecord() {
    return $this->getFirstValue('is_local');
  }

  /**
   * Returns the license status.
   */
  public function getLicenseStatus() {
    return $this->getMetadataField('license_status');
  }

  /**
   * Returns the catalogue location.
   */
  public function getCatalogueLocation() {
    return $this->getMetadataField('catalogue_location');
  }

  /**
   * Returns the call number.
   */
  public function getCallNumber() {
    return $this->getMetadataField('call_number');
  }

  /**
   * Return the metadata field value for a source (default "local").
   */
  public function getMetadataField($field, $source = 'local') {
    return $this->getFirstValue("metadata_{$source}_{$field}");
  }

  /**
   * Return the first metadata value found, iterating through sources.
   */
  public function getFirstMetadataField($field, $sources = ['local', 'oclc']) {
    foreach ($sources as $source) {
      $value = $this->getMetadataField($field, $source);
      if (!empty($value)) {
        return $value;
      }
    }

    return NULL;
  }

  /**
   * Return the first field value from the index, or NULL.
   */
  private function getFirstValue($field) {
    if ($this->item instanceof Record) {
      return $this->getRecordValue($field);
    }

    $itemField = $this->item->getField($field);
    if (empty($itemField)) {
      return NULL;
    }
    $values = $itemField->getValues();
    $result = $values[0] ?? NULL;
    if (!is_null($result)) {
      $result = (string) $result;
    }
    return $result;
  }

  /**
   * Return a record field value the way the index stores it, or NULL.
   */
  private function getRecordValue($field) {
    $name = self::RECORD_FIELDS[$field] ?? preg_replace('/^metadata_local_/', '', $field);
    if (!$this->item->hasField($name) || $this->item->get($name)->isEmpty()) {
      return NULL;
    }

    $item = $this->item->get($name)->first();
    switch ($this->item->getFieldDefinition($name)->getType()) {
      case 'entity_reference':
        return $item->entity ? (string) $item->entity->label() : NULL;

      case 'boolean':
        // The index returns booleans as "1" or "".
        return $item->value ? '1' : '';

      case 'datetime':
        // The index returns dates as timestamps (date-only values at noon).
        return $item->date ? (string) $item->date->getTimestamp() : NULL;
    }

    return (string) $item->{$item->mainPropertyName()};
  }

}

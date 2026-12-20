<?php

declare(strict_types=1);

namespace Drupal\rest_core;

use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\ModuleHandlerInterface;

/**
 * Turns a module's *.rest_model.yml into node types, fields, vocabularies,
 * default terms, form/view displays and listing views.
 *
 * Everything created carries an enforced dependency on the declaring module,
 * so uninstalling the module (switching the feature off) removes it again.
 *
 * Model format (see any rest_* module):
 *
 * @code
 * types:
 *   rest_event:
 *     label: Event
 *     description: '...'
 *     path: events            # listing page (optional)
 *     sort: { field: start, order: ASC }
 *     upcoming: start          # only future items in the listing (optional)
 *     vocabularies: [rest_event_type]
 *     fields:
 *       start: { type: datetime, label: Starts, required: true }
 * vocabularies:
 *   rest_event_type: { label: 'Event types', terms: [Community, Workshop] }
 * @endcode
 */
final class ModelManager {

  /**
   * Field type map: model type => [field type, storage settings, field settings].
   */
  private const TYPES = [
    'text' => ['string', ['max_length' => 255], []],
    'textarea' => ['string_long', [], []],
    'url' => ['link', [], ['link_type' => 17, 'title' => 0]],
    'email' => ['email', [], []],
    'tel' => ['telephone', [], []],
    'date' => ['datetime', ['datetime_type' => 'date'], []],
    'datetime' => ['datetime', ['datetime_type' => 'datetime'], []],
    'number' => ['decimal', ['precision' => 12, 'scale' => 6], []],
    'select' => ['list_string', [], []],
    'checkbox' => ['boolean', [], []],
    'attachment' => ['file', [], ['file_extensions' => 'pdf doc docx xls xlsx ppt pptx csv txt odt ods', 'file_directory' => 'documents/[date:custom:Y]-[date:custom:m]']],
    'post' => ['entity_reference', ['target_type' => 'node'], []],
  ];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ModuleExtensionList $moduleList,
    private readonly EntityDisplayRepositoryInterface $displayRepository,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Reads a module's model, or NULL when it has none.
   */
  public function load(string $module): ?array {
    if (!$this->moduleList->exists($module)) {
      return NULL;
    }
    $file = $this->moduleList->getPath($module) . '/' . $module . '.rest_model.yml';
    if (!is_file($file)) {
      return NULL;
    }
    $model = Yaml::decode((string) file_get_contents($file));
    return is_array($model) ? $model : NULL;
  }

  /**
   * All restaurant feature modules on disk: [name => ['installed' => bool, 'required' => bool, ...]].
   */
  public function features(): array {
    $out = [];
    foreach ($this->moduleList->getList() as $name => $ext) {
      if (!str_starts_with($name, 'rest_') || $name === 'rest_core') {
        continue;
      }
      $info = $ext->info;
      $out[$name] = [
        'name' => $info['name'] ?? $name,
        'description' => $info['description'] ?? '',
        'group' => $info['rest_group'] ?? 'Content',
        'required' => !empty($info['rest_required']),
        'installed' => $this->moduleHandler->moduleExists($name),
      ];
    }
    ksort($out);
    return $out;
  }

  /**
   * Node bundles a module declares.
   */
  public function bundles(string $module): array {
    // Types marked "extends" only add fields to another feature's type.
    return array_keys(array_filter($this->load($module)['types'] ?? [], static fn($t) => empty($t['extends'])));
  }

  /**
   * Field machine name for a model field. Max 32 characters.
   */
  public static function fieldName(string $bundle, string $key): string {
    $name = 'field_' . preg_replace('/^rest_/', '', $bundle) . '_' . $key;
    return substr($name, 0, 32);
  }

  /**
   * Field machine name for a vocabulary reference.
   */
  public static function vocabField(string $vid): string {
    return substr('field_' . preg_replace('/^rest_/', '', $vid), 0, 32);
  }

  /**
   * Builds the model of a module. Safe to run twice.
   */
  public function install(string $module): void {
    $model = $this->load($module);
    if (!$model) {
      return;
    }
    $enforced = ['enforced' => ['module' => [$module]]];

    foreach ($model['vocabularies'] ?? [] as $vid => $v) {
      $this->vocabulary($vid, $v, $enforced);
    }

    foreach ($model['types'] ?? [] as $bundle => $t) {
      $storage = $this->entityTypeManager->getStorage('node_type');
      if (!empty($t['extends']) && !$storage->load($bundle)) {
        continue;
      }
      if (!$storage->load($bundle)) {
        $type = $storage->create([
          'type' => $bundle,
          'name' => $t['label'] ?? $bundle,
          'description' => $t['description'] ?? '',
          'new_revision' => TRUE,
          'display_submitted' => FALSE,
          'preview_mode' => 1,
        ]);
        $type->set('dependencies', $enforced);
        $type->save();
      }

      $this->field('field_rest_summary', $bundle, 'Summary', 'string_long', [], [], FALSE, $enforced, 'Short summary shown in listings and search results.');
      $this->field('field_rest_body', $bundle, 'Body', 'text_long', [], [], FALSE, $enforced);

      $form = $this->displayRepository->getFormDisplay('node', $bundle);
      $view = $this->displayRepository->getViewDisplay('node', $bundle);
      $teaser = $this->displayRepository->getViewDisplay('node', $bundle, 'teaser');
      $form->setComponent('title', ['weight' => -10]);
      $form->setComponent('field_rest_summary', ['weight' => -9, 'type' => 'string_textarea', 'settings' => ['rows' => 3]]);
      $form->setComponent('field_rest_body', ['weight' => 50]);
      $view->setComponent('field_rest_body', ['label' => 'hidden', 'weight' => 50]);
      $teaser->setComponent('field_rest_summary', ['label' => 'hidden', 'weight' => 0]);

      $weight = 0;
      foreach ($t['fields'] ?? [] as $key => $f) {
        $name = self::fieldName($bundle, $key);
        [$type, $storageSettings, $fieldSettings] = self::TYPES[$f['type'] ?? 'text'] ?? self::TYPES['text'];
        if (($f['type'] ?? '') === 'select') {
          // Runtime format (value => label); Drupal converts it to config format on save.
          $storageSettings['allowed_values'] = [];
          foreach ($f['options'] ?? [] as $value => $label) {
            $storageSettings['allowed_values'][(string) $value] = (string) $label;
          }
        }
        if (($f['type'] ?? '') === 'post') {
          $fieldSettings['handler'] = 'default:node';
          $fieldSettings['handler_settings'] = ['target_bundles' => [($f['bundle'] ?? 'page') => ($f['bundle'] ?? 'page')]];
        }
        $this->field($name, $bundle, $f['label'] ?? $key, $type, $storageSettings, $fieldSettings, !empty($f['required']), $enforced, $f['help'] ?? '');
        $weight++;
        $form->setComponent($name, ['weight' => $weight]);
        if (empty($f['hidden'])) {
          $view->setComponent($name, ['label' => 'inline', 'weight' => $weight] + $this->formatter($f['type'] ?? 'text'));
        }
      }

      foreach ($t['vocabularies'] ?? [] as $vid) {
        $name = self::vocabField($vid);
        $this->field($name, $bundle, $this->vocabLabel($vid), 'entity_reference', ['target_type' => 'taxonomy_term'], [
          'handler' => 'default:taxonomy_term',
          'handler_settings' => ['target_bundles' => [$vid => $vid], 'auto_create' => FALSE],
        ], FALSE, $enforced, '', -1);
        $form->setComponent($name, ['type' => 'options_select', 'weight' => 40]);
        $view->setComponent($name, ['label' => 'inline', 'weight' => 45, 'type' => 'entity_reference_label']);
      }

      $form->save();
      $view->save();
      $teaser->save();
      $this->grantEditor($bundle, $t['vocabularies'] ?? []);

      if (!empty($t['path'])) {
        $this->listing($module, $bundle, $t);
      }
    }
  }

  /**
   * Lets the editing roles work with a feature's content.
   *
   * Content editor comes from the core recipe; A role that does not exist is skipped.
   */
  private function grantEditor(string $bundle, array $vocabularies): void {
    $roles = [
      'content_editor' => ['create %s content', 'edit any %s content', 'edit own %s content', 'delete own %s content', 'view %s revisions', 'revert %s revisions'],
    ];
    foreach ($roles as $id => $patterns) {
      $role = $this->entityTypeManager->getStorage('user_role')->load($id);
      if (!$role) {
        continue;
      }
      foreach ($patterns as $pattern) {
        $role->grantPermission(sprintf($pattern, $bundle));
      }
      if ($id !== 'rest_author') {
        foreach ($vocabularies as $vid) {
          $role->grantPermission('create terms in ' . $vid);
          $role->grantPermission('edit terms in ' . $vid);
        }
      }
      $role->save();
    }
  }

  /**
   * Creates storage (if missing) and the bundle field.
   */
  private function field(string $name, string $bundle, string $label, string $type, array $storageSettings, array $fieldSettings, bool $required, array $enforced, string $help = '', int $cardinality = 1): void {
    $storages = $this->entityTypeManager->getStorage('field_storage_config');
    if (!$storages->load('node.' . $name)) {
      $storage = $storages->create([
        'field_name' => $name,
        'entity_type' => 'node',
        'type' => $type,
        'settings' => $storageSettings,
        'cardinality' => $cardinality,
      ]);
      $storage->set('dependencies', $enforced);
      $storage->save();
    }
    $fields = $this->entityTypeManager->getStorage('field_config');
    if (!$fields->load('node.' . $bundle . '.' . $name)) {
      $field = $fields->create([
        'field_name' => $name,
        'entity_type' => 'node',
        'bundle' => $bundle,
        'label' => $label,
        'required' => $required,
        'description' => $help,
        'settings' => $fieldSettings,
      ]);
      $field->set('dependencies', $enforced);
      $field->save();
    }
  }

  private function formatter(string $type): array {
    return match ($type) {
      'datetime' => ['type' => 'datetime_default', 'settings' => ['format_type' => 'medium']],
      'date' => ['type' => 'datetime_default', 'settings' => ['format_type' => 'html_date']],
      'email' => ['type' => 'email_mailto'],
      'tel' => ['type' => 'telephone_link'],
      'post' => ['type' => 'entity_reference_label'],
      'attachment' => ['type' => 'file_default'],
      default => [],
    };
  }

  private function vocabulary(string $vid, array $v, array $enforced): void {
    $storage = $this->entityTypeManager->getStorage('taxonomy_vocabulary');
    if (!$storage->load($vid)) {
      $vocab = $storage->create([
        'vid' => $vid,
        'name' => $v['label'] ?? $vid,
        'description' => $v['description'] ?? '',
      ]);
      $vocab->set('dependencies', $enforced);
      $vocab->save();
      $terms = $this->entityTypeManager->getStorage('taxonomy_term');
      foreach ($v['terms'] ?? [] as $weight => $name) {
        $terms->create(['vid' => $vid, 'name' => $name, 'weight' => $weight])->save();
      }
    }
  }

  private function vocabLabel(string $vid): string {
    $vocab = $this->entityTypeManager->getStorage('taxonomy_vocabulary')->load($vid);
    return $vocab ? (string) $vocab->label() : $vid;
  }

  /**
   * Creates a listing page view from the bundled template.
   */
  private function listing(string $module, string $bundle, array $t): void {
    $id = 'rest_' . preg_replace('/^rest_/', '', $bundle);
    $views = $this->entityTypeManager->getStorage('view');
    if ($views->load($id)) {
      return;
    }
    $data = Yaml::decode((string) file_get_contents(__DIR__ . '/../assets/listing-view.yml'));
    $data['id'] = $id;
    $data['label'] = $t['label_plural'] ?? ($t['label'] ?? $bundle);
    $data['description'] = 'Listing of ' . ($t['label'] ?? $bundle) . ' (rest_core).';
    $data['module'] = 'views';
    $data['tag'] = 'rest';
    $data['dependencies'] = ['enforced' => ['module' => [$module]]];

    $opts = &$data['display']['default']['display_options'];
    $opts['title'] = $data['label'];
    $opts['empty']['area_text_custom']['content'] = 'Nothing has been published yet.';
    unset($opts['empty']['node_listing_empty'], $opts['filters']['promote'], $opts['sorts']['sticky']);
    $opts['filters']['type'] = [
      'id' => 'type',
      'table' => 'node_field_data',
      'field' => 'type',
      'entity_type' => 'node',
      'entity_field' => 'type',
      'plugin_id' => 'bundle',
      'operator' => 'in',
      'value' => [$bundle => $bundle],
      'group' => 1,
    ];
    if (!empty($t['sort']['field'])) {
      $sortField = $t['sort']['field'];
      $order = strtoupper($t['sort']['order'] ?? 'ASC') === 'DESC' ? 'DESC' : 'ASC';
      if ($sortField === 'title') {
        $opts['sorts'] = ['title' => ['id' => 'title', 'table' => 'node_field_data', 'field' => 'title', 'entity_type' => 'node', 'entity_field' => 'title', 'plugin_id' => 'standard', 'order' => $order]];
      }
      else {
        $name = self::fieldName($bundle, $sortField);
        $opts['sorts'] = [$name . '_value' => ['id' => $name . '_value', 'table' => 'node__' . $name, 'field' => $name . '_value', 'plugin_id' => in_array($t['fields'][$sortField]['type'] ?? '', ['date', 'datetime'], TRUE) ? 'datetime' : 'standard', 'order' => $order] + (in_array($t['fields'][$sortField]['type'] ?? '', ['date', 'datetime'], TRUE) ? ['granularity' => 'second'] : [])];
      }
    }
    if (!empty($t['upcoming'])) {
      $name = self::fieldName($bundle, $t['upcoming']);
      $opts['filters'][$name . '_value'] = [
        'id' => $name . '_value',
        'table' => 'node__' . $name,
        'field' => $name . '_value',
        'plugin_id' => 'datetime',
        'operator' => '>=',
        'value' => ['min' => '', 'max' => '', 'value' => 'now', 'type' => 'offset'],
        'group' => 1,
      ];
    }
    $data['display']['page_1']['display_options']['path'] = $t['path'];
    $view = $views->create($data);
    $view->save();
  }

}

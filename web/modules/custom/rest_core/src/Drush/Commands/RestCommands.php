<?php

declare(strict_types=1);

namespace Drupal\rest_core\Drush\Commands;

use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Extension\ModuleInstallerInterface;
use Drupal\rest_core\ModelManager;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Drush: rest:features, rest:enable, rest:disable, rest:profile.
 */
final class RestCommands extends DrushCommands {

  public function __construct(
    private readonly ModelManager $model,
    private readonly ModuleInstallerInterface $installer,
  ) {
    parent::__construct();
  }

  public static function create(ContainerInterface $container): static {
    return new static($container->get('rest_core.model'), $container->get('module_installer'));
  }

  /**
   * List restaurant features and whether they are on.
   */
  #[CLI\Command(name: 'rest:features')]
  #[CLI\FieldLabels(labels: ['feature' => 'Feature', 'group' => 'Group', 'status' => 'Status', 'required' => 'Required'])]
  public function features(array $options = ['format' => 'table']): RowsOfFields {
    $rows = [];
    foreach ($this->model->features() as $name => $f) {
      $rows[] = ['feature' => $name, 'group' => $f['group'], 'status' => $f['installed'] ? 'on' : 'off', 'required' => $f['required'] ? 'yes' : ''];
    }
    return new RowsOfFields($rows);
  }

  /**
   * Switch features on.
   */
  #[CLI\Command(name: 'rest:enable')]
  #[CLI\Argument(name: 'features', description: 'Feature modules, e.g. rest_events rest_meetings.')]
  public function enable(array $features): void {
    $this->installer->install($features);
    $this->logger()->success('Switched on: ' . implode(', ', $features));
  }

  /**
   * Switch features off (uninstalls the modules and removes their content types).
   */
  #[CLI\Command(name: 'rest:disable')]
  #[CLI\Argument(name: 'features', description: 'Feature modules.')]
  #[CLI\Option(name: 'force', description: 'Also switch off required features.')]
  public function disable(array $features, array $options = ['force' => FALSE]): void {
    $all = $this->model->features();
    $features = array_values(array_filter($features, fn($f) => isset($all[$f]) && ($options['force'] || !$all[$f]['required'])));
    if ($features) {
      $this->installer->uninstall($features);
    }
    $this->logger()->success('Switched off: ' . (implode(', ', $features) ?: 'nothing'));
  }

  /**
   * Apply a site profile (a recipe in recipes/) to the feature set.
   *
   * Switches on the rest_* modules the recipe installs and, unless --keep,
   * switches off other optional restaurant features that have no content.
   */
  #[CLI\Command(name: 'rest:profile')]
  #[CLI\Argument(name: 'recipe', description: 'Recipe folder name, e.g. rest_municipal_standard.')]
  #[CLI\Option(name: 'keep', description: 'Keep features the profile does not list.')]
  #[CLI\Option(name: 'dry-run', description: 'Only print the plan.')]
  public function profile(string $recipe, array $options = ['keep' => FALSE, 'dry-run' => FALSE]): void {
    $file = DRUPAL_ROOT . '/../recipes/' . basename($recipe) . '/recipe.yml';
    if (!is_file($file)) {
      throw new \RuntimeException("Recipe $recipe not found in recipes/.");
    }
    $wanted = self::recipeModules($file);
    $all = $this->model->features();
    $enable = array_values(array_filter($wanted, fn($m) => isset($all[$m]) && !$all[$m]['installed']));
    $disable = [];
    if (!$options['keep']) {
      foreach ($all as $name => $f) {
        if ($f['installed'] && !$f['required'] && !in_array($name, $wanted, TRUE)) {
          $disable[] = $name;
        }
      }
    }
    $this->io()->writeln('Switch on: ' . (implode(', ', $enable) ?: '-'));
    $this->io()->writeln('Switch off: ' . (implode(', ', $disable) ?: '-'));
    if ($options['dry-run']) {
      return;
    }
    if ($enable) {
      $this->installer->install($enable);
    }
    if ($disable) {
      $this->installer->uninstall($disable);
    }
    $this->logger()->success("Profile $recipe applied.");
  }

  /**
   * rest_* modules a recipe installs, following its included recipes.
   */
  public static function recipeModules(string $file): array {
    $data = Yaml::decode((string) file_get_contents($file));
    $modules = array_values(array_filter($data['install'] ?? [], fn($m) => str_starts_with($m, 'rest_')));
    foreach ($data['recipes'] ?? [] as $sub) {
      $subFile = dirname($file, 2) . '/' . basename($sub) . '/recipe.yml';
      if (is_file($subFile)) {
        $modules = array_merge($modules, self::recipeModules($subFile));
      }
    }
    return array_values(array_unique($modules));
  }

}

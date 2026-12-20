<?php

declare(strict_types=1);

namespace Drupal\rest_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\rest_core\ModelManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists restaurant features and their state.
 */
final class FeaturesController extends ControllerBase {

  public function __construct(private readonly ModelManager $model) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('rest_core.model'));
  }

  public function list(): array {
    $rows = [];
    foreach ($this->model->features() as $name => $f) {
      $rows[] = [
        ['data' => ['#markup' => '<strong>' . htmlspecialchars($f['name']) . '</strong><br><small>' . htmlspecialchars($f['description']) . '</small>']],
        $f['group'],
        $f['installed'] ? $this->t('On') : $this->t('Off'),
        $f['required'] ? $this->t('Required') : '',
        "drush rest:" . ($f['installed'] ? 'disable ' : 'enable ') . $name,
      ];
    }
    return [
      'links' => [
        '#type' => 'link',
        '#title' => $this->t('Switch features on the Extend page'),
        '#url' => Url::fromRoute('system.modules_list'),
      ],
      'table' => [
        '#type' => 'table',
        '#caption' => $this->t('Installed restaurant features'),
        '#header' => [$this->t('Feature'), $this->t('Group'), $this->t('Status'), '', $this->t('Drush')],
        '#rows' => $rows,
      ],
    ];
  }

}

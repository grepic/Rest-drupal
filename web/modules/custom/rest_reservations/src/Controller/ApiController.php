<?php

declare(strict_types=1);

namespace Drupal\rest_reservations\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Flood\FloodInterface;
use Drupal\rest_reservations\RequestHandler;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * POST /api/rest/requests: JSON endpoint for a headless frontend.
 */
final class ApiController extends ControllerBase {

  public function __construct(
    private readonly RequestHandler $handler,
    private readonly FloodInterface $flood,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('rest_reservations.handler'), $container->get('flood'));
  }

  public function submit(Request $request): JsonResponse {
    if (!$this->flood->isAllowed('rest_reservations.api', 10, 3600)) {
      return new JsonResponse(['ok' => FALSE, 'errors' => ['form' => 'too_many']], 429);
    }
    $this->flood->register('rest_reservations.api', 3600);
    $data = json_decode((string) $request->getContent(), TRUE);
    $result = $this->handler->submit(is_array($data) ? $data : []);
    unset($result['id']);
    return new JsonResponse($result, $result['ok'] ? 201 : 422);
  }

}

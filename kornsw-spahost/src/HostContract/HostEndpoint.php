<?php

declare(strict_types=1);

namespace KornSW\SpaHost\HostContract;

use KornSW\SpaHost\Apps\AppRepository;
use KornSW\SpaHost\Apps\HostedApp;
use KornSW\SpaHost\Security\AccessGuard;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * HTTP binding of the host contract: 'POST <rest base>/kornsw-spahost/v1/host/<app id>/<Operation>' with the UJMW
 * request wrapper as JSON body. Authentication is the WordPress session cookie plus the REST nonce header
 * ('X-WP-Nonce', CSRF protection); without a valid nonce WordPress treats the caller as anonymous.
 * HTTP 403 / 404 are transport failures (app not accessible, operation not offered); invocation failures are
 * HTTP 200 with a UJMW 'fault'.
 */
final class HostEndpoint {

  public const REST_NAMESPACE = 'kornsw-spahost/v1';

  public function __construct(
    private readonly AppRepository $repository,
    private readonly AccessGuard $accessGuard,
    private readonly HostService $hostService
  ) {
  }

  /**
   * Registers the REST route.
   */
  public function register(): void {
    add_action('rest_api_init', [$this, 'registerRoutes']);
  }

  /**
   * rest_api_init callback.
   */
  public function registerRoutes(): void {
    register_rest_route(self::REST_NAMESPACE, '/host/(?P<appId>[a-z0-9][a-z0-9-]{0,63})/(?P<operation>[A-Za-z][A-Za-z0-9]{0,63})', [
      'methods' => 'POST',
      'callback' => [$this, 'handle'],
      'permission_callback' => [$this, 'checkPermission'],
    ]);
  }

  /**
   * Permission callback: the app must exist, be enabled and accessible to the caller, and offer the operation.
   */
  public function checkPermission(WP_REST_Request $request): bool|WP_Error {
    $app = $this->findApp($request);
    if ($app === null) {
      return new WP_Error('kornsw_spahost_unknown_app', 'Unknown application.', ['status' => 404]);
    }
    if (!$this->accessGuard->canAccess($app)) {
      return new WP_Error('kornsw_spahost_access_denied', 'Access to this application is not permitted.', ['status' => 403]);
    }
    if (!$this->hostService->isAllowed($app, (string)$request->get_param('operation'))) {
      return new WP_Error('kornsw_spahost_operation_not_offered', 'Operation not offered by this host.', ['status' => 404]);
    }
    return true;
  }

  /**
   * Executes the operation and returns the UJMW response wrapper.
   */
  public function handle(WP_REST_Request $request): WP_REST_Response {
    $app = $this->findApp($request);
    $body = json_decode($request->get_body(), true);
    if ($request->get_body() === '') {
      $body = [];
    }
    if ($app === null || !is_array($body)) {
      $response = new WP_REST_Response(HostService::fault('Request body must be a JSON object (UJMW request wrapper).'), 200);
    } else {
      $response = new WP_REST_Response($this->hostService->invoke($app, (string)$request->get_param('operation'), $body), 200);
    }
    $response->header('Cache-Control', 'no-store, private');
    return $response;
  }

  private function findApp(WP_REST_Request $request): ?HostedApp {
    $app = $this->repository->find((string)$request->get_param('appId'));
    if ($app === null || !$app->isServable()) {
      return null;
    }
    return $app;
  }

}

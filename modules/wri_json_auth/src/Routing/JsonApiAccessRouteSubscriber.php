<?php

namespace Drupal\wri_json_auth\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Restricts JSON:API routes by permission; write routes need an extra one.
 */
class JsonApiAccessRouteSubscriber extends RouteSubscriberBase {

  /**
   * HTTP methods that don't modify data.
   */
  const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS', 'TRACE'];

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection) {
    foreach ($collection as $route) {
      // JSON:API flags its routes with this default; Entity Share pulls through
      // them, so this is what keeps shared content off the public web.
      if (!$route->getDefault('_is_jsonapi')) {
        continue;
      }
      $methods = $route->getMethods();
      // A route with no methods accepts all of them, so treat it as a write.
      if (!$methods || array_diff($methods, self::SAFE_METHODS)) {
        // A comma in _permission means AND.
        $route->setRequirement('_permission', 'access jsonapi resources,update jsonapi resources');
      }
      else {
        $route->setRequirement('_permission', 'access jsonapi resources');
      }
    }
  }

}

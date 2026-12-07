<?php

namespace Drupal\wri_json_auth\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Restricts all JSON:API routes to users with 'access jsonapi resources'.
 */
class JsonApiAccessRouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection) {
    foreach ($collection as $route) {
      // JSON:API flags its routes with this default; Entity Share pulls through
      // them, so this is what keeps shared content off the public web.
      if ($route->getDefault('_is_jsonapi')) {
        $route->setRequirement('_permission', 'access jsonapi resources');
      }
    }
  }

}

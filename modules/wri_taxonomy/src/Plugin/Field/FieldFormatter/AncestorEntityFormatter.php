<?php

namespace Drupal\wri_taxonomy\Plugin\Field\FieldFormatter;

use Drupal\Core\Field\Plugin\Field\FieldFormatter\EntityReferenceEntityFormatter;

/**
 * Rendered entity, falling back to the nearest ancestor term's value.
 *
 * @FieldFormatter(
 *   id = "wri_ancestor_entity_view",
 *   label = @Translation("Rendered entity, or parent term's"),
 *   field_types = {
 *     "entity_reference"
 *   }
 * )
 */
class AncestorEntityFormatter extends EntityReferenceEntityFormatter {

  use AncestorFallbackTrait;

}

<?php

namespace Drupal\wri_taxonomy\Plugin\Field\FieldFormatter;

use Drupal\media\Plugin\Field\FieldFormatter\MediaThumbnailFormatter;

/**
 * Media thumbnail, falling back to the nearest ancestor term's value.
 *
 * @FieldFormatter(
 *   id = "wri_ancestor_media_thumbnail",
 *   label = @Translation("Thumbnail, or parent term's"),
 *   field_types = {
 *     "entity_reference"
 *   }
 * )
 */
class AncestorMediaThumbnailFormatter extends MediaThumbnailFormatter {

  use AncestorFallbackTrait;

}

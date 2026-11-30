<?php

namespace Drupal\wri_block\Plugin\DsField\Block;

use Drupal\ds\Plugin\DsField\DsFieldBase;

/**
 * Plugin that renders the title of a block.
 *
 * @DsField(
 *   id = "block_label",
 *   title = @Translation("Layout Block Label"),
 *   entity_type = "block_content",
 *   provider = "block_content"
 * )
 */
class BlockLabel extends DsFieldBase {

  /**
   * {@inheritdoc}
   */
  public function build() {
    // This needs to be added at the preprocess block level. This just holds
    // the place.
    $block = $this->entity();
    $info = $block->info->value;
    // Hide placeholder labels backfilled by wri_block_update_10505; keep the
    // empty markup so wri_block_preprocess_block() can still swap in a label.
    $placeholder = \Drupal::config('block_content.type.' . $block->bundle())->getOriginal('label', FALSE) . ' ' . $block->id();
    if ($info === $placeholder) {
      $info = '';
    }
    return [
      '#markup' => $info,
    ];
  }

}

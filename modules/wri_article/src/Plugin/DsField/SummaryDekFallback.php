<?php

namespace Drupal\wri_article\Plugin\DsField;

/**
 * Renders the body summary, falling back to the dek (intro).
 *
 * @DsField(
 *   id = "summary_dek_fallback",
 *   title = @Translation("Body summary with dek fallback"),
 *   entity_type = "node",
 *   ui_limit = {"*|*"}
 * )
 */
class SummaryDekFallback extends DekSummaryFallback {

  /**
   * {@inheritdoc}
   */
  public function build() {
    $entity = $this->configuration['entity'];
    if ($entity->hasField('body') && !empty($entity->body->summary)) {
      // Same wrapper as the dek so both fallbacks pick up the same styles.
      return [
        '#markup' => '<div class="clearfix text-formatted field field--name-field-intro field--type-text-long field--label-hidden field__item"><p>' . $entity->body->summary . '</p></div>',
      ];
    }
    return parent::build();
  }

}

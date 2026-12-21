<?php

namespace Drupal\wri_taxonomy\Plugin\Field\FieldFormatter;

use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Render\BubbleableMetadata;

/**
 * Renders the nearest ancestor term's value when a term's field is empty.
 */
trait AncestorFallbackTrait {

  /**
   * {@inheritdoc}
   */
  public static function isApplicable(FieldDefinitionInterface $field_definition) {
    return $field_definition->getTargetEntityTypeId() === 'taxonomy_term' && parent::isApplicable($field_definition);
  }

  /**
   * {@inheritdoc}
   */
  public function view(FieldItemListInterface $items, $langcode = NULL) {
    if (!$items->isEmpty()) {
      return parent::view($items, $langcode);
    }

    [$source, $cacheability] = wri_taxonomy_inherited_field($items->getEntity(), $items->getName());
    $elements = [];
    if ($source) {
      // A clone, so the displayed term itself is never changed.
      $fallback = clone $items;
      $fallback->setValue($source->get($items->getName())->getValue(), FALSE);
      $this->prepareView([$items->getEntity()->id() => $fallback]);
      $elements = parent::view($fallback, $langcode);
    }
    BubbleableMetadata::createFromRenderArray($elements)->merge($cacheability)->applyTo($elements);
    return $elements;
  }

}

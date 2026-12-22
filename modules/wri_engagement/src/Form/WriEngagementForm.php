<?php

namespace Drupal\wri_engagement\Form;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configure WRI Engagement settings for this site.
 */
class WriEngagementForm extends ConfigFormBase implements ContainerInjectionInterface {
  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    $instance = parent::create($container);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'wri_engagement_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['wri_engagement.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $options = [];
    $webform_ids = $this->entityTypeManager->getStorage('webform')->getQuery()->accessCheck(FALSE)->execute();
    $webforms = $this->entityTypeManager->getStorage('webform')->loadMultiple($webform_ids);
    $options[] = '- None -';
    foreach ($webforms as $id => $value) {
      $options[$id] = $value->label();
    }
    $form['download_interrupter'] = [
      '#type' => 'select',
      '#title' => $this->t('File interrupter CTA'),
      '#description' => $this->t('Display this form to users who have not yet provided their information to download files'),
      '#options' => $options,
      '#default_value' => $this->config('wri_engagement.settings')->get('download_interrupter'),
    ];
    $form['skip_link_at_top'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show the skip link at the top of the form'),
      '#description' => $this->t('Moves the "No thanks. Proceed to download." link directly below the form title. When unchecked, the link stays where it is placed in the webform.'),
      '#default_value' => (bool) $this->config('wri_engagement.settings')->get('skip_link_at_top'),
    ];
    $form['skip_link_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Skip link text'),
      '#description' => $this->t('Replaces the default link text. Leave blank to use the text set in the webform.'),
      '#placeholder' => $this->t('No thanks. Proceed to download.'),
      '#maxlength' => 255,
      '#default_value' => $this->config('wri_engagement.settings')->get('skip_link_text') ?? '',
    ];
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $this->config('wri_engagement.settings')
      ->set('download_interrupter', $form_state->getValue('download_interrupter'))
      ->set('skip_link_at_top', (bool) $form_state->getValue('skip_link_at_top'))
      ->set('skip_link_text', trim($form_state->getValue('skip_link_text')))
      ->save();
    parent::submitForm($form, $form_state);
  }

}

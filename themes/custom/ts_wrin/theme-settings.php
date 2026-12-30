<?php

/**
 * @file
 * Theme settings override file.
 */

use Drupal\Core\File\Exception\FileException;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StreamWrapper\StreamWrapperManager;
use Drupal\file\Entity\File;

/**
 * Implements hook_form_system_theme_settings_alter().
 */
function ts_wrin_form_system_theme_settings_alter(&$form, FormStateInterface $form_state) {
  $form["logo"]["settings"]['logo_link'] = [
    '#type' => 'url',
    '#title' => t('Link logo to an external URL'),
    '#default_value' => theme_get_setting('logo_link', 'ts_wrin'),
    '#description' => t('If you want the logo to link to an external site, like wri.org, enter it here. If left empty, the logo will link to the homepage of this site.'),
  ];
  // Set up the white logo form.
  $form['white_logo'] = [
    '#type' => 'details',
    '#title' => t('White Logo image'),
    '#open' => TRUE,
  ];
  $form['white_logo']['settings'] = [
    '#type' => 'container',
    '#states' => [
        // Hide the logo settings when using the default logo.
      'invisible' => [
        'input[name="white_default_logo"]' => ['checked' => TRUE],
      ],
    ],
  ];
  $form['white_logo']['settings']['white_logo_path'] = [
    '#type' => 'textfield',
    '#title' => t('Path to custom logo'),
    '#default_value' => theme_get_setting('white_logo.path'),
  ];
  $form['white_logo']['settings']['white_logo_upload'] = [
    '#type' => 'file',
    '#title' => t('Upload logo image'),
    '#description' => t("If you don't have direct file access to the server, use this field to upload your logo."),
    '#upload_validators' => [
      'FileExtension' => [
        'extensions' => 'jpg jpeg gif png svg',
      ],
    ],
  ];
  $form['#validate'][] = 'ts_wrin_settings_form_system_theme_settings_validate';
  $form['#submit'][] = 'ts_wrin_settings_form_system_theme_settings_submit';
}

/**
 * Validate the settings form.
 */
function ts_wrin_settings_form_system_theme_settings_validate(&$form, FormStateInterface $form_state) {

  // Check for a new uploaded logo.
  if (isset($form['white_logo'])) {
    $file = _file_save_upload_from_form($form['white_logo']['settings']['white_logo_upload'], $form_state, 0);
    if ($file) {
      // Put the temporary file in form_values so we can save it on submit.
      $form_state->setValue('white_logo_upload', $file);
    }
  }

  // If the user provided a path for a logo or favicon file, make sure a file
  // exists at that path.
  if ($form_state->getValue('white_logo_path')) {
    $values['white_logo_path'] = ts_wrin_settings_form_validate_path($form_state->getValue('white_logo_path'));
    if (!$values['white_logo_path']) {
      $form_state->setErrorByName('white_logo_path', t('The custom logo path is invalid.'));
    }
  }
}

/**
 * Submit the settings form.
 *
 * This runs before ThemeSettingsForm::submitForm(), which saves the config
 * object changed here along with the remaining form values.
 */
function ts_wrin_settings_form_system_theme_settings_submit(&$form, FormStateInterface $form_state) {
  $values = $form_state->getValues();
  $config = \Drupal::service('config.factory')->getEditable('ts_wrin.settings');
  $file_system = \Drupal::service('file_system');
  $default_scheme = 'public';
  try {
    if (!empty($values['logo_upload'])) {
      $filename = $file_system->copy($values['logo_upload']->getFileUri(), $default_scheme . '://');
      $values['logo_path'] = $filename;
      $values['default_logo'] = 0;
      $file = File::load($values['logo_upload']->id());
      $file->setFileUri($filename);
      $file->setPermanent();
      $file->save();
      // The file is already in place, so give the core handler its path.
      $form_state->setValue('logo_path', $filename);
      $form_state->setValue('default_logo', 0);
      $form_state->unsetValue('logo_upload');
    }
  }
  catch (FileException $e) {
    // Ignore.
  }

  try {
    if (!empty($values['white_logo_upload'])) {
      $filename = $file_system->copy($values['white_logo_upload']->getFileUri(), $default_scheme . '://');
      $values['white_logo_path'] = $filename;
      $file = File::load($values['white_logo_upload']->id());
      $file->setFileUri($filename);
      $file->setPermanent();
      $file->save();
    }
  }
  catch (FileException $e) {
    // Ignore.
  }
  $form_state->unsetValue('white_logo_upload');
  // If the user entered a path relative to the system files directory for
  // a logo or favicon, store a public:// URI so the theme system can handle it.
  if (!empty($values['white_logo_path'])) {
    $values['white_logo_path'] = ts_wrin_settings_form_validate_path($values['white_logo_path']);
  }

  if (!empty($values['white_logo_path'])) {
    $config->set('white_logo.path', $values['white_logo_path']);
  }
  $form_state->unsetValue('white_logo_path');

  $logo_path = empty($values['default_logo']) && !empty($values['logo_path']) ? ts_wrin_settings_form_validate_path($values['logo_path']) : '';
  _ts_wrin_save_logo_dimensions([
    'logo' => (string) $logo_path,
    'white_logo' => (string) $config->get('white_logo.path'),
  ]);
}

/**
 * Measures the logos and saves their dimensions in state.
 *
 * They are kept in state because each environment measures its own files, and
 * a config import would remove dimensions that a site hasn't exported.
 *
 * @param string[] $paths
 *   Logo paths or URIs, keyed by theme setting: 'logo' or 'white_logo'. Use an
 *   empty string for a logo that isn't in use.
 *
 * @return string[]
 *   The paths that couldn't be measured.
 *
 * @see _ts_wrin_get_logo_dimensions()
 */
function _ts_wrin_save_logo_dimensions(array $paths): array {
  $saved = [];
  $paths = array_filter($paths);
  foreach ($paths as $logo => $path) {
    if ($dimensions = _ts_wrin_get_image_dimensions($path)) {
      $saved[$logo] = ['path' => $path] + $dimensions;
    }
  }
  \Drupal::state()->set('ts_wrin.logo_dimensions', $saved);
  return array_values(array_diff_key($paths, $saved));
}

/**
 * Gets the intrinsic dimensions of an image, including SVGs.
 *
 * SVG dimensions come from the root element's width and height attributes, or
 * from its viewBox when those are missing or use relative units.
 *
 * @param string $path
 *   A stream wrapper URI, or a path relative to the Drupal root.
 *
 * @return array
 *   An array with integer 'width' and 'height' keys, or an empty array if the
 *   dimensions can't be determined.
 */
function _ts_wrin_get_image_dimensions(string $path): array {
  if (!is_file($path)) {
    return [];
  }

  if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'svg') {
    $size = @getimagesize($path);
    $width = $size[0] ?? 0;
    $height = $size[1] ?? 0;
  }
  else {
    $svg = @simplexml_load_string((string) file_get_contents($path), \SimpleXMLElement::class, LIBXML_NONET);
    if ($svg === FALSE) {
      return [];
    }
    $absolute_length = '/^\s*(\d*\.?\d+)(px)?\s*$/';
    if (preg_match($absolute_length, (string) $svg['width'], $width_match) && preg_match($absolute_length, (string) $svg['height'], $height_match)) {
      $width = $width_match[1];
      $height = $height_match[1];
    }
    else {
      $view_box = preg_split('/[\s,]+/', trim((string) $svg['viewBox']));
      $width = $view_box[2] ?? 0;
      $height = $view_box[3] ?? 0;
    }
  }

  $width = (int) round((float) $width);
  $height = (int) round((float) $height);
  return $width > 0 && $height > 0 ? ['width' => $width, 'height' => $height] : [];
}

/**
 * Validate the path.
 *
 * @see \Drupal\system\Form\ThemeSettingsForm::validatePath()
 */
function ts_wrin_settings_form_validate_path($path) {
  $file_system = \Drupal::service('file_system');
  // Absolute local file paths are invalid.
  if ($file_system->realpath($path) == $path) {
    return FALSE;
  }
  // A path relative to the Drupal root or a fully qualified URI is valid.
  if (is_file($path)) {
    return $path;
  }
  // Prepend 'public://' for relative file paths within public filesystem.
  if (StreamWrapperManager::getScheme($path) === FALSE) {
    $path = 'public://' . $path;
  }
  if (is_file($path)) {
    return $path;
  }
  return FALSE;
}

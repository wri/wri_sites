<?php

/**
 * @file
 * Enables modules and site configuration for the wri_sites profile.
 */

use Drupal\Core\File\FileSystemInterface;

/**
 * Implements hook_modules_installed().
 */
function wri_sites_modules_installed($modules, $is_syncing) {
  // Locale downloads .po files into translations:// but won't recreate it if
  // files/ was reset (e.g. after a DB import without files).
  $dir = 'translations://';
  \Drupal::service('file_system')->prepareDirectory($dir, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);
}

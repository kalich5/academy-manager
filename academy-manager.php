<?php
/**
 * Plugin Name: Academy Manager
 * Description: Teaching management system for teachers, students, schedules, lessons, substitutions and payroll.
 * Version: 0.1.0
 * Requires at least: 7.0
 * Requires PHP: 8.3
 * Author: Michal Janata
 * License: MIT
 * Text Domain: academy-manager
 * Domain Path: /languages
 *
 * @package AcademyManager
 */

defined( 'ABSPATH' ) || exit;

const ACADEMY_MANAGER_VERSION = '0.1.0';
const ACADEMY_MANAGER_FILE    = __FILE__;

require __DIR__ . '/src/autoload.php';

register_activation_hook( __FILE__, [ AcademyManager\Database\Migrator::class, 'migrate' ] );
register_deactivation_hook( __FILE__, [ AcademyManager\Services\GenerationService::class, 'unschedule' ] );
add_action( 'plugins_loaded', [ AcademyManager\Plugin::class, 'boot' ] );

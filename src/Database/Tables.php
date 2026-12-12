<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Database;

/** The bundle's own tables. A fresh install runs CREATE; uninstall runs DROP. */
final class Tables
{
    public const CREATE = [
        'CREATE TABLE IF NOT EXISTS `catlyn_workspace_class_config` (
            `class_id` VARCHAR(50) NOT NULL,
            `config` JSON NOT NULL,
            `modification_date` INT UNSIGNED NOT NULL,
            `user_modification` INT UNSIGNED NULL,
            PRIMARY KEY (`class_id`)
        ) DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE IF NOT EXISTS `catlyn_workspace_view` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `class_id` VARCHAR(50) NOT NULL,
            `user_id` INT UNSIGNED NOT NULL,
            `name` VARCHAR(190) NOT NULL,
            `state` JSON NOT NULL,
            `shared_roles` JSON NOT NULL,
            `class_default` TINYINT(1) NOT NULL DEFAULT 0,
            `creation_date` INT UNSIGNED NOT NULL,
            `modification_date` INT UNSIGNED NOT NULL,
            PRIMARY KEY (`id`),
            KEY `class_user` (`class_id`, `user_id`)
        ) DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE IF NOT EXISTS `catlyn_workspace_view_default` (
            `user_id` INT UNSIGNED NOT NULL,
            `class_id` VARCHAR(50) NOT NULL,
            `view_id` INT UNSIGNED NOT NULL,
            PRIMARY KEY (`user_id`, `class_id`)
        ) DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE IF NOT EXISTS `catlyn_workspace_channel` (
            `code` VARCHAR(50) NOT NULL,
            `name` VARCHAR(100) NOT NULL,
            `icon` VARCHAR(255) NULL,
            `locales` JSON NOT NULL,
            `sort` INT NOT NULL DEFAULT 0,
            PRIMARY KEY (`code`)
        ) DEFAULT CHARSET=utf8mb4',
        "INSERT IGNORE INTO `catlyn_workspace_channel` (`code`, `name`, `locales`, `sort`) VALUES ('default', 'Default', '[]', 0)",
        'CREATE TABLE IF NOT EXISTS `catlyn_workspace_completeness_rule` (
            `class_id` VARCHAR(50) NOT NULL,
            `channel` VARCHAR(50) NOT NULL,
            `locale` VARCHAR(10) NOT NULL,
            `fields` JSON NOT NULL,
            PRIMARY KEY (`class_id`, `channel`, `locale`)
        ) DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE IF NOT EXISTS `catlyn_workspace_completeness` (
            `object_id` INT UNSIGNED NOT NULL,
            `channel` VARCHAR(50) NOT NULL,
            `locale` VARCHAR(10) NOT NULL,
            `class_id` VARCHAR(50) NOT NULL,
            `score` TINYINT UNSIGNED NOT NULL,
            `missing` JSON NOT NULL,
            `updated` INT UNSIGNED NOT NULL,
            PRIMARY KEY (`object_id`, `channel`, `locale`),
            KEY `class_score` (`class_id`, `channel`, `locale`, `score`)
        ) DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE IF NOT EXISTS `catlyn_workspace_job` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `type` VARCHAR(50) NOT NULL,
            `user_id` INT UNSIGNED NOT NULL,
            `class_id` VARCHAR(50) NULL,
            `label` VARCHAR(255) NOT NULL,
            `status` VARCHAR(20) NOT NULL,
            `total` INT UNSIGNED NOT NULL DEFAULT 0,
            `processed` INT UNSIGNED NOT NULL DEFAULT 0,
            `failed` INT UNSIGNED NOT NULL DEFAULT 0,
            `payload` JSON NOT NULL,
            `result` JSON NULL,
            `created` INT UNSIGNED NOT NULL,
            `finished` INT UNSIGNED NULL,
            PRIMARY KEY (`id`),
            KEY `user_created` (`user_id`, `created`)
        ) DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE IF NOT EXISTS `catlyn_workspace_dashboard` (
            `user_id` INT UNSIGNED NOT NULL,
            `layout` JSON NOT NULL,
            `modified` INT UNSIGNED NOT NULL,
            PRIMARY KEY (`user_id`)
        ) DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE IF NOT EXISTS `catlyn_workspace_object_source` (
            `object_id` INT UNSIGNED NOT NULL,
            `source` VARCHAR(20) NOT NULL,
            PRIMARY KEY (`object_id`),
            KEY `source` (`source`)
        ) DEFAULT CHARSET=utf8mb4',
        // objects that existed before: no owner means a script or import created them
        "INSERT IGNORE INTO `catlyn_workspace_object_source` (`object_id`, `source`)
            SELECT `id`, IF(IFNULL(`userOwner`, 0) = 0, 'import', 'admin') FROM `objects` WHERE `type` IN ('object', 'variant')",
    ];

    /** Added in Version20261211000000. */
    public const CREATE_ACCOUNT = [
        'CREATE TABLE IF NOT EXISTS `catlyn_workspace_preference` (
            `user_id` INT UNSIGNED NOT NULL,
            `name` VARCHAR(100) NOT NULL,
            `value` JSON NOT NULL,
            PRIMARY KEY (`user_id`, `name`)
        ) DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE IF NOT EXISTS `catlyn_workspace_password_reset` (
            `token_hash` CHAR(64) NOT NULL,
            `user_id` INT UNSIGNED NOT NULL,
            `expires_at` INT UNSIGNED NOT NULL,
            `used_at` INT UNSIGNED NULL,
            PRIMARY KEY (`token_hash`),
            KEY `user` (`user_id`)
        ) DEFAULT CHARSET=utf8mb4',
    ];

    /** Added in Version20261213000000. */
    public const CREATE_ACCESS = [
        // Catlyn roles have no description or lock flag of their own
        'CREATE TABLE IF NOT EXISTS `catlyn_workspace_role_meta` (
            `role_id` INT UNSIGNED NOT NULL,
            `description` TEXT NULL,
            `locked` TINYINT(1) NOT NULL DEFAULT 0,
            PRIMARY KEY (`role_id`)
        ) DEFAULT CHARSET=utf8mb4',
        'CREATE TABLE IF NOT EXISTS `catlyn_workspace_audit` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `created` INT UNSIGNED NOT NULL,
            `user_id` INT UNSIGNED NOT NULL,
            `user_name` VARCHAR(50) NOT NULL,
            `action` VARCHAR(50) NOT NULL,
            `target_type` VARCHAR(20) NOT NULL,
            `target_id` INT UNSIGNED NOT NULL,
            `target_name` VARCHAR(50) NOT NULL,
            `changes` JSON NOT NULL,
            PRIMARY KEY (`id`),
            KEY `target` (`target_type`, `target_id`, `created`),
            KEY `created` (`created`)
        ) DEFAULT CHARSET=utf8mb4',
    ];

    public const CREATE_CLASS_EDITOR = [
        // the previous definition, in the classic export format, before each save
        'CREATE TABLE IF NOT EXISTS `catlyn_workspace_class_backup` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `class_id` VARCHAR(50) NOT NULL,
            `class_name` VARCHAR(190) NOT NULL,
            `created` INT UNSIGNED NOT NULL,
            `user_id` INT UNSIGNED NULL,
            `user_name` VARCHAR(50) NULL,
            `reason` VARCHAR(20) NOT NULL,
            `definition` LONGTEXT NOT NULL,
            PRIMARY KEY (`id`),
            KEY `class` (`class_id`, `created`)
        ) DEFAULT CHARSET=utf8mb4',
    ];

    /** Apps an admin switched on or off in the marketplace; no row means on. */
    public const CREATE_APPS = [
        'CREATE TABLE IF NOT EXISTS `catlyn_workspace_app` (
            `id` VARCHAR(100) NOT NULL,
            `enabled` TINYINT(1) NOT NULL DEFAULT 1,
            `modification_date` INT UNSIGNED NOT NULL,
            `user_modification` INT UNSIGNED NULL,
            PRIMARY KEY (`id`)
        ) DEFAULT CHARSET=utf8mb4',
    ];

    /** Public links to single assets; a link works until it expires or is deleted. */
    public const CREATE_SHARES = [
        'CREATE TABLE IF NOT EXISTS `catlyn_workspace_asset_share` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `token` VARCHAR(64) NOT NULL,
            `asset_id` INT UNSIGNED NOT NULL,
            `user_id` INT UNSIGNED NULL,
            `created` INT UNSIGNED NOT NULL,
            `expires` INT UNSIGNED NULL,
            `hits` INT UNSIGNED NOT NULL DEFAULT 0,
            `last_access` INT UNSIGNED NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `token` (`token`),
            KEY `asset` (`asset_id`)
        ) DEFAULT CHARSET=utf8mb4',
    ];

    public const DROP = [
        'DROP TABLE IF EXISTS `catlyn_workspace_asset_share`',
        'DROP TABLE IF EXISTS `catlyn_workspace_app`',
        'DROP TABLE IF EXISTS `catlyn_workspace_class_backup`',
        'DROP TABLE IF EXISTS `catlyn_workspace_audit`',
        'DROP TABLE IF EXISTS `catlyn_workspace_role_meta`',
        'DROP TABLE IF EXISTS `catlyn_workspace_password_reset`',
        'DROP TABLE IF EXISTS `catlyn_workspace_preference`',
        'DROP TABLE IF EXISTS `catlyn_workspace_object_source`',
        'DROP TABLE IF EXISTS `catlyn_workspace_dashboard`',
        'DROP TABLE IF EXISTS `catlyn_workspace_job`',
        'DROP TABLE IF EXISTS `catlyn_workspace_completeness`',
        'DROP TABLE IF EXISTS `catlyn_workspace_completeness_rule`',
        'DROP TABLE IF EXISTS `catlyn_workspace_channel`',
        'DROP TABLE IF EXISTS `catlyn_workspace_view_default`',
        'DROP TABLE IF EXISTS `catlyn_workspace_view`',
        'DROP TABLE IF EXISTS `catlyn_workspace_class_config`',
    ];
}

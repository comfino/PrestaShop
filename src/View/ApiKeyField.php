<?php
/**
 * Copyright since 2007 PrestaShop SA and Contributors
 * PrestaShop is an International Registered Trademark & Property of PrestaShop SA
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/OSL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to https://devdocs.prestashop.com/ for more information.
 *
 * @author    PrestaShop SA and Contributors <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

namespace Comfino\View;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Masked API key fields of the settings page (same behavior in the ComfinoPay modules for PrestaShop, WooCommerce and
 * Magento):
 * - the stored key is never written into the page; the field is an empty password input;
 * - a hint below the field shows the last 4 characters of the stored key;
 * - an empty field keeps the stored key; the test environment key is removed only with its "Remove saved key" checkbox,
 *   the production key can only be replaced;
 * - a newly entered key is checked against the API before it is saved.
 *
 * All decisions are made on the stored value of the scope being edited, so an empty save in one shop never copies or
 * clears the key of another.
 */
final class ApiKeyField
{
    public const ACTION_KEEP = 'keep';
    public const ACTION_SET = 'set';
    public const ACTION_CLEAR = 'clear';

    /** Suffix of the "Remove saved key" checkbox name. */
    public const REMOVE_SUFFIX = '_REMOVE';

    /**
     * Last 4 characters of the stored key, or an empty string when nothing is stored.
     */
    public static function getHint(?string $storedKey): string
    {
        $storedKey = trim((string) $storedKey);

        if ($storedKey === '') {
            return '';
        }

        return strlen($storedKey) > 4 ? substr($storedKey, -4) : '';
    }

    /**
     * Decides what a save does with a key field.
     *
     * @param string $submittedKey Value of the field (empty when left untouched)
     * @param string $storedKey Key stored in the scope being edited
     * @param bool $removeRequested State of the "Remove saved key" checkbox (ignored for a required key)
     * @param bool $required Whether a key must exist after the save (the production key)
     *
     * @return array{action: string, value: string, valid: bool} action: keep (write nothing), set (save and verify the
     *                                                          new value) or clear; valid: false when a required key
     *                                                          is missing
     */
    public static function resolve(string $submittedKey, string $storedKey, bool $removeRequested, bool $required): array
    {
        $submittedKey = trim($submittedKey);
        $storedKey = trim($storedKey);

        if ($submittedKey !== '') {
            return ['action' => self::ACTION_SET, 'value' => $submittedKey, 'valid' => true];
        }

        if ($removeRequested && !$required) {
            return ['action' => self::ACTION_CLEAR, 'value' => '', 'valid' => true];
        }

        return ['action' => self::ACTION_KEEP, 'value' => $storedKey, 'valid' => !$required || $storedKey !== ''];
    }

    /**
     * Template variables of one key field.
     *
     * @return array<string, mixed>
     */
    public static function getTemplateVariables(
        string $fieldName,
        ?string $storedKey,
        bool $removable,
        string $placeholder = ''
    ): array {
        return [
            'api_key_field_name' => $fieldName,
            'api_key_field_hint' => self::getHint($storedKey),
            'api_key_field_stored' => trim((string) $storedKey) !== '',
            'api_key_field_removable' => $removable,
            'api_key_field_remove_name' => $fieldName . self::REMOVE_SUFFIX,
            'api_key_field_placeholder' => $placeholder,
        ];
    }
}

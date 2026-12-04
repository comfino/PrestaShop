{**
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
 *}
<b>{l s="Latest available version" mod="comfino"}:</b>
<b style="color: {if $update_row_available}orange{else}green{/if}">{$update_row_version|escape:"html":"UTF-8"}</b>
({if $update_row_available}{l s="update it in Modules > Module Manager" mod="comfino"}{if $update_row_release_notes_url}, <a href="{$update_row_release_notes_url|escape:"html":"UTF-8"}" target="_blank" rel="noopener noreferrer">{l s="View release notes" mod="comfino"}</a>{/if}{else}{l s="up to date" mod="comfino"}{/if})
{if $update_row_checked_at}<small style="color: #666">{l s="Last checked" mod="comfino"}: {$update_row_checked_at|escape:"html":"UTF-8"} UTC</small>{/if}

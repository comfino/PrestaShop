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

{* The stored key is never written into the page: the field is always empty, the hint shows its last 4 characters. *}
<input type="password" name="{$api_key_field_name|escape:'htmlall':'UTF-8'}" id="{$api_key_field_name|escape:'htmlall':'UTF-8'}"
       value="" class="form-control" autocomplete="new-password" spellcheck="false"
       {if $api_key_field_placeholder}placeholder="{$api_key_field_placeholder|escape:'htmlall':'UTF-8'}"{/if}>
<p class="help-block">
    {if $api_key_field_stored}
        {if $api_key_field_hint}
            {l s="Saved key ending in" mod="comfino"} &hellip;{$api_key_field_hint|escape:'htmlall':'UTF-8'}.
        {else}
            {l s="A key is saved." mod="comfino"}
        {/if}
        {l s="Leave the field empty to keep it." mod="comfino"}
    {else}
        {l s="No key saved." mod="comfino"}
    {/if}
</p>
{if $api_key_field_removable && $api_key_field_stored}
    <div class="checkbox">
        <label>
            <input type="checkbox" name="{$api_key_field_remove_name|escape:'htmlall':'UTF-8'}" value="1">
            {l s="Remove saved key" mod="comfino"}
        </label>
    </div>
{/if}

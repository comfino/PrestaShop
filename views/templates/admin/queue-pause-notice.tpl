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

{* Server-rendered, escaped markup inside an inert <template>: no value is ever interpolated into script code. Not
   dismissable: it disappears by itself once the waiting cancellations of the shop have been sent. *}
<template id="comfino-queue-pause-notice-template">
<div class="row">
    <div class="alert alert-warning comfino-queue-pause-notice" style="margin: 15px;">
        <h4 style="margin-top: 0">{l s="ComfinoPay: order cancellations on hold" mod="comfino"}</h4>
        <ul>
            {foreach from=$paused_shops item=paused_shop}
                <li>
                    {$paused_shop.shop|escape:'htmlall':'UTF-8'} &ndash;
                    {if $paused_shop.reason == 'credentials'}
                        {l s="ComfinoPay rejected the API key. Check the API key in the payment settings of this shop." mod="comfino"}
                    {else}
                        {l s="ComfinoPay could not be reached. The cancellations will be sent again automatically." mod="comfino"}
                    {/if}
                </li>
            {/foreach}
        </ul>
        <a href="{$module_url|escape:'html':'UTF-8'}">{l s="Plugin diagnostics" mod="comfino"}</a>
    </div>
</div>
</template>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const template = document.getElementById('comfino-queue-pause-notice-template');
        const dashboard = document.querySelector('div#dashboard');

        if (template && dashboard) {
            dashboard.insertBefore(template.content.cloneNode(true), dashboard.firstChild);
        }
    });
</script>

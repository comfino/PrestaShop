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

{* Every value is escaped here: shop names are merchant data. *}
<div class="comfino-queue-status">
    {if $queue_diagnostics.circuit_open}
        <div class="alert alert-danger" role="alert">
            {l s="ComfinoPay did not answer several times in a row. The ComfinoPay payment option is hidden from the checkout for a few minutes and comes back on its own." mod="comfino"}
        </div>
    {/if}
    {if $queue_diagnostics.paused_shops}
        <div class="alert alert-warning" role="alert">
            <strong>{l s="Order cancellations are on hold for these shops:" mod="comfino"}</strong>
            <ul style="margin-top: 5px;">
                {foreach from=$queue_diagnostics.paused_shops item=paused_shop}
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
        </div>
    {/if}
    <table class="table">
        <tbody>
            <tr>
                <td>{l s="Last successful connection to ComfinoPay" mod="comfino"}</td>
                <td>{if $queue_diagnostics.last_success}{$queue_diagnostics.last_success|escape:'htmlall':'UTF-8'}{else}&ndash;{/if}</td>
            </tr>
            <tr>
                <td>{l s="Failed connections in a row" mod="comfino"}</td>
                <td>
                    {$queue_diagnostics.consecutive_failures|intval}
                    {if $queue_diagnostics.last_failure}({l s="last:" mod="comfino"} {$queue_diagnostics.last_failure|escape:'htmlall':'UTF-8'}){/if}
                </td>
            </tr>
            <tr>
                <td>{l s="Shop clock compared with ComfinoPay" mod="comfino"}</td>
                <td>
                    {if $queue_diagnostics.clock_offset}
                        {if $queue_diagnostics.clock_offset.offset > 0}+{/if}{$queue_diagnostics.clock_offset.offset|intval} s
                        ({l s="measured:" mod="comfino"} {$queue_diagnostics.clock_offset.measured_at|escape:'htmlall':'UTF-8'})
                        {if !$queue_diagnostics.clock_offset.within_tolerance}
                            <br><span class="text-danger">{l s="The shop server clock is not set correctly. The ComfinoPay payment window may not load until the server time is corrected." mod="comfino"}</span>
                        {/if}
                    {else}&ndash;{/if}
                </td>
            </tr>
            <tr>
                <td>{l s="Retries of order cancellations" mod="comfino"}</td>
                <td>{if $queue_diagnostics.queue_enabled}{l s="enabled" mod="comfino"}{else}{l s="disabled" mod="comfino"}{/if}</td>
            </tr>
            <tr>
                <td>{l s="Order cancellations waiting to be sent" mod="comfino"}</td>
                <td>{if $queue_diagnostics.pending_total === null}{l s="unknown (the queue table cannot be read; use Module reset)" mod="comfino"}{else}{$queue_diagnostics.pending_total|intval}{/if}</td>
            </tr>
            <tr>
                <td>{l s="Error reports waiting to be sent" mod="comfino"}</td>
                <td>{if $queue_diagnostics.pending_reports === null}&ndash;{else}{$queue_diagnostics.pending_reports|intval}{/if}</td>
            </tr>
            {foreach from=$queue_diagnostics.pending_by_shop item=shop_pending}
                <tr>
                    <td style="padding-left: 25px;">{$shop_pending.shop|escape:'htmlall':'UTF-8'}</td>
                    <td>{if $shop_pending.pending === null}&ndash;{else}{$shop_pending.pending|intval}{/if}</td>
                </tr>
            {/foreach}
            <tr>
                <td>{l s="Last sending of waiting cancellations" mod="comfino"}</td>
                <td>
                    {if $queue_diagnostics.last_drain}
                        {$queue_diagnostics.last_drain.at|escape:'htmlall':'UTF-8'}:
                        {l s="sent" mod="comfino"} {$queue_diagnostics.last_drain.processed|intval},
                        {l s="to retry" mod="comfino"} {$queue_diagnostics.last_drain.requeued|intval},
                        {l s="not due yet" mod="comfino"} {$queue_diagnostics.last_drain.not_due|intval},
                        {l s="given up" mod="comfino"} {$queue_diagnostics.last_drain.dead_lettered|intval},
                        {l s="still waiting" mod="comfino"} {$queue_diagnostics.last_drain.remaining|intval}
                    {else}
                        &ndash;
                    {/if}
                </td>
            </tr>
            <tr>
                <td>{l s="Module files" mod="comfino"}</td>
                <td>
                    {if $queue_diagnostics.files_manifest_stale}
                        {l s="not checked (the file list belongs to another version)" mod="comfino"}
                    {elseif !$queue_diagnostics.files_manifest_available}
                        {l s="not checked (this package has no file list)" mod="comfino"}
                    {elseif $queue_diagnostics.files_consistent}
                        {l s="all files match this version" mod="comfino"}
                    {else}
                        <span class="text-danger">
                            {l s="Module files from different versions detected. Upload the module package again." mod="comfino"}
                        </span>
                        {if $queue_diagnostics.files_manifest_version}
                            <br>{l s="File list version:" mod="comfino"} {$queue_diagnostics.files_manifest_version|escape:'htmlall':'UTF-8'}
                        {/if}
                        {if $queue_diagnostics.files_mismatched}
                            <ul style="margin: 5px 0 0;">
                                {foreach from=$queue_diagnostics.files_mismatched item=mismatched_file}
                                    <li><code>{$mismatched_file|escape:'htmlall':'UTF-8'}</code></li>
                                {/foreach}
                            </ul>
                        {/if}
                    {/if}
                </td>
            </tr>
        </tbody>
    </table>
    {if $queue_diagnostics.queue_enabled}
        <p class="help-block">
            {l s="Waiting cancellations are sent automatically on a shop visit once ComfinoPay answers again (at most once a minute), after a status update from ComfinoPay, by the hourly task of the Cron tasks manager module, or on a call to:" mod="comfino"}
            <code>{$queue_drain_url|escape:'htmlall':'UTF-8'}</code>
        </p>
        <button type="submit" name="submit_queue_drain" class="btn btn-default">
            {l s="Send waiting cancellations now" mod="comfino"}
        </button>
    {/if}
</div>

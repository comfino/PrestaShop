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

namespace Comfino\Queue;

use Comfino\Api\ApiClient;
use Comfino\Common\Backend\Queue\DeadLetterReporterInterface;
use Comfino\DebugLogger;
use Comfino\ErrorLogger;
use Comfino\Extended\Api\Dto\Plugin\OperationContext;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Records a queued request the queue gave up on: rejected as invalid by the API, or still failing after the last
 * attempt. A given-up order cancellation goes to ComfinoPay error reporting, as the direct cancellation did before the
 * queue; a given-up error report stays in the debug log.
 */
final class DeadLetterReporter implements DeadLetterReporterInterface
{
    public function report($request, $error): void
    {
        // Called while the queue holds a batch and on the inline submit() path, where an exception is not caught.
        try {
            DebugLogger::logEvent(
                '[QUEUE_DEAD_LETTER]',
                'Queued request given up.',
                [
                    'operationType' => $request->operationType,
                    'tenantKey' => $request->tenantKey,
                    'attempts' => $request->attempts,
                    'idOrder' => $request->payload['idOrder'] ?? null,
                    'exception' => get_class($error),
                ]
            );

            if ($request->operationType !== CancelOrderHandler::OPERATION_TYPE) {
                /* A given-up error report is not reported again: the report would go to the same queue and could be
                   given up the same way. */
                return;
            }

            ErrorLogger::init();

            /* Reported without counting toward the payment-option circuit: a request given up after its last attempt
               says nothing about whether ComfinoPay answers now. */
            ApiClient::reportApiError(
                'Order cancellation given up (ComfinoPay API)',
                $error,
                OperationContext::OrderCancellation
            );
        } catch (\Throwable $e) {
            // Reporting is best effort.
        }
    }
}

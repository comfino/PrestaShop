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

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Decides whether an ordinary shop request should send the waiting queue at its end.
 *
 * Without the cron task of the PrestaShop "Cron tasks manager" module, nothing else sends a cancellation that waited out
 * a ComfinoPay outage until ComfinoPay calls the shop again. A request that looks at the queue costs a cache read, so the
 * look itself is limited to one per interval; only when requests are waiting does the request schedule a drain, and the
 * drain keeps its own cooldown after a failed attempt.
 */
final class TrafficDrainGate
{
    /** @var callable(): bool */
    private $claimLook;
    /** @var callable(): ?int */
    private $countPending;
    /** @var callable(): void */
    private $scheduleDrain;

    /**
     * @param callable(): bool $claimLook Returns true when no request looked at the queue within the interval, and records this look
     * @param callable(): ?int $countPending Number of waiting requests, null when the queue table cannot be read
     * @param callable(): void $scheduleDrain Sends the waiting requests at the end of the current request
     */
    public function __construct(callable $claimLook, callable $countPending, callable $scheduleDrain)
    {
        $this->claimLook = $claimLook;
        $this->countPending = $countPending;
        $this->scheduleDrain = $scheduleDrain;
    }

    /**
     * Never throws: the request that runs it must end the same way with or without the queue.
     *
     * @return bool Whether a drain was scheduled
     */
    public function run(): bool
    {
        try {
            if (!($this->claimLook)()) {
                return false;
            }

            if ((int) ($this->countPending)() <= 0) {
                return false;
            }

            ($this->scheduleDrain)();

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}

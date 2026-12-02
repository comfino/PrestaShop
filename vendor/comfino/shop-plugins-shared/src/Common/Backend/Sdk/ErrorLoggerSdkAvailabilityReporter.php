<?php

declare(strict_types=1);

namespace Comfino\Common\Backend\Sdk;

use Comfino\Common\Backend\ErrorLogger;
use Comfino\Extended\Api\Dto\Plugin\ErrorCategory;
use Comfino\Extended\Api\Dto\Plugin\ErrorSeverity;
use Comfino\Extended\Api\Dto\Plugin\OperationContext;

final class ErrorLoggerSdkAvailabilityReporter implements SdkAvailabilityReporterInterface
{
    /**
     * @var \Comfino\Common\Backend\ErrorLogger
     */
    private $errorLogger;
    public const CODE_UNAVAILABLE = 'SDK_UNAVAILABLE';
    public const CODE_RECOVERED = 'SDK_RECOVERED';

    public function __construct(ErrorLogger $errorLogger)
    {
        $this->errorLogger = $errorLogger;
    }

    /**
     * @param int $since
     * @param int $asset
     * @param int $failures
     * @param bool $emergency
     * @param bool|null $online
     */
    public function reportUnavailable($since, $asset, $failures, $emergency, $online): void
    {
        $details = [
            'sdkAsset' => $asset,
            'sdkFailures' => $failures,
            'sdkSince' => $since,
            'sdkEmergency' => $emergency,
        ];

        if ($online !== null) {
            $details['sdkOnline'] = $online;
        }

        $this->errorLogger->sendError(
            ErrorCategory::from(ErrorCategory::Other),
            ErrorSeverity::from(ErrorSeverity::Warning),
            OperationContext::from(OperationContext::PaywallRendering),
            self::CODE_UNAVAILABLE,
            sprintf(
                'Web Frontend SDK unavailable for shoppers: %d %s since %s UTC (%s, emergency mode %s).',
                $failures,
                $failures === 1 ? 'failure' : 'failures',
                gmdate('Y-m-d H:i:s', $since),
                SdkAsset::label($asset),
                $emergency ? 'on' : 'off'
            ),
            null,
            null,
            null,
            null,
            $details
        );
    }

    /**
     * @param int $since
     * @param int $durationSeconds
     * @param int $failures
     */
    public function reportRecovered($since, $durationSeconds, $failures): void
    {
        $this->errorLogger->sendError(
            ErrorCategory::from(ErrorCategory::Other),
            ErrorSeverity::from(ErrorSeverity::Info),
            OperationContext::from(OperationContext::PaywallRendering),
            self::CODE_RECOVERED,
            sprintf(
                'Web Frontend SDK available again after %d s (%d %s).',
                $durationSeconds,
                $failures,
                $failures === 1 ? 'failure' : 'failures'
            ),
            null,
            null,
            null,
            null,
            [
                'sdkSince' => $since,
                'sdkDurationSec' => $durationSeconds,
                'sdkFailures' => $failures,
            ]
        );
    }
}

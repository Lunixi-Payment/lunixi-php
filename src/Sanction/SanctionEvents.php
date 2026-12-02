<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * Catalogue of sanction/screening webhook event types (same signed envelope as
 * payment/subscription webhooks). The screening and monitoring events also fire
 * from KYC's AML screening, so a receiver should reconcile by the carried
 * customer/session reference. The bulk screening events carry `batchId`; their
 * event id is `<type>:<batchId>`.
 */
final class SanctionEvents
{
    public const MATCH_DETECTED = 'screening.match.detected';
    public const FALSE_POSITIVE_CLEARED = 'screening.false_positive.cleared';
    public const MONITORING_ALERT_CREATED = 'ongoing_monitoring.alert.created';
    public const MONITORING_CLEAR = 'ongoing_monitoring.clear';

    /** A bulk screening job finished: `batchId, status, counts, scopeHash, resultsSha256, startedAt, finishedAt, expiresAt`. */
    public const BATCH_SCREENING_COMPLETED = 'sanction.batch_screening.completed';

    /** A bulk screening job failed: the completed payload plus `failureCode`. */
    public const BATCH_SCREENING_FAILED = 'sanction.batch_screening.failed';

    /** A bulk screening job's rows, results and reports were erased: `batchId, erasedAt, certificateSha256`. */
    public const BATCH_SCREENING_ERASED = 'sanction.batch_screening.erased';

    /**
     * A monitored subject's country was added to the FATF call-for-action list:
     * `monitoredEntityId, externalCustomerId?, subjectName, fields[], country, listCode,
     * listName, listDate, listVersionId, screeningRequestId, detectedAt, caseId, severity?`.
     * Event id `sanction.monitoring.jurisdiction_risk_found:<finding id>`.
     */
    public const MONITORING_JURISDICTION_RISK_FOUND = 'sanction.monitoring.jurisdiction_risk_found';

    private function __construct()
    {
    }
}

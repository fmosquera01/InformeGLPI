<?php
declare(strict_types=1);

namespace GlpiPlugin\Informeglopi;

use RuntimeException;

/** Protects the exact report content approved by the technical signature. */
final class ReportIntegrity
{
    private const DOCUMENT_FIELDS = [
        'report_number', 'report_date', 'itemtype', 'items_id', 'asset_snapshot',
        'recipients_json', 'prepared_by_users_id', 'reviewer_users_id', 'subject',
        'book_value', 'background', 'diagnosis', 'cause', 'damage_type',
        'recommendations', 'activities', 'observations',
    ];

    public static function fingerprint(array $reportFields): string
    {
        $document = [];
        foreach (self::DOCUMENT_FIELDS as $field) {
            $document[$field] = $reportFields[$field] ?? null;
        }

        return hash('sha256', json_encode(
            $document,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ));
    }

    /** Older reports without fingerprints remain compatible. */
    public static function assertUnchanged(int $reportId, array $reportFields): void
    {
        global $DB;
        $cycle = max(1, (int) ($reportFields['current_cycle'] ?? 1));
        $expected = null;

        foreach ($DB->request([
            'SELECT' => ['changes_json'],
            'FROM' => 'glpi_plugin_informeglopi_history',
            'WHERE' => ['reports_id' => $reportId, 'action' => 'technical_signed'],
            'ORDER' => ['id DESC'],
        ]) as $row) {
            $changes = json_decode((string) ($row['changes_json'] ?? '{}'), true);
            if (!is_array($changes) || (int) ($changes['cycle_number'] ?? 0) !== $cycle) {
                continue;
            }
            $expected = (string) ($changes['document_sha256'] ?? '');
            break;
        }

        // Backward compatibility for signatures created before this protection.
        if ($expected === null || $expected === '') {
            return;
        }

        if (!hash_equals($expected, self::fingerprint($reportFields))) {
            throw new RuntimeException(__('La información del informe cambió después de la firma técnica. Se bloqueó la firma o generación del PDF para proteger la integridad del documento.', 'informeglpi'));
        }
    }
}

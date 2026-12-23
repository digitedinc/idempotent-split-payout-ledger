<?php
declare(strict_types=1);

namespace DigitedInc\Ledger;

use PDO;
use RuntimeException;

final class SplitPayoutEngine
{
    public function __construct(
        private PDO $pdo,
        private string $webhookSecret
    ) {}

    public function verifySignature(string $rawPayload, string $providedSig): bool
    {
        $expected = hash_hmac('sha256', $rawPayload, $this->webhookSecret);
        return hash_equals($expected, $providedSig);
    }

    /**
     * Processes a payment event idempotently and records a penny-exact split payout.
     *
     * @return array{code:int,status:string,audit_hash:string,gross:float,fee:float,net:float}
     */
    public function commitEvent(string $eventId, string $orderRef, float $gross, int $feePct = 15): array
    {
        $eventId  = trim($eventId);
        $orderRef = trim($orderRef);
        if ($eventId === '' || $orderRef === '' || $gross <= 0) {
            throw new RuntimeException('Invalid event payload parameters.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT gross_amount, platform_fee, vendor_net, audit_hash
                 FROM split_payout_ledger
                 WHERE event_id = ? LIMIT 1 FOR UPDATE'
            );
            $stmt->execute([$eventId]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                $this->pdo->commit();
                return [
                    'code'       => 200,
                    'status'     => 'DUPLICATE_IGNORED',
                    'audit_hash' => (string)$existing['audit_hash'],
                    'gross'      => (float)$existing['gross_amount'],
                    'fee'        => (float)$existing['platform_fee'],
                    'net'        => (float)$existing['vendor_net'],
                ];
            }

            $gross = round($gross, 2);
            $fee   = round($gross * ($feePct / 100), 2);
            $net   = round($gross - $fee, 2);
            $hash  = hash('sha256', sprintf('%s|%s|%.2f|%.2f', $eventId, $orderRef, $gross, $net));

            $ins = $this->pdo->prepare(
                'INSERT INTO split_payout_ledger
                 (event_id, order_ref, gross_amount, platform_fee, vendor_net, audit_hash)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([$eventId, $orderRef, $gross, $fee, $net, $hash]);
            $this->pdo->commit();

            return [
                'code'       => 201,
                'status'     => 'COMMITTED',
                'audit_hash' => $hash,
                'gross'      => $gross,
                'fee'        => $fee,
                'net'        => $net,
            ];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}

<?php

declare(strict_types=1);

require __DIR__ . '/config.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json');
    echo json_encode(['status' => 'method not allowed']);
    exit;
}

$raw = file_get_contents('php://input');
$notification = json_decode(is_string($raw) ? $raw : '', true);
if (!is_array($notification) || !midtrans_signature_valid($notification)) {
    error_log('Midtrans notification rejected: invalid signature or payload');
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['status' => 'invalid signature']);
    exit;
}

$gross = (int) round((float) ($notification['gross_amount'] ?? 0));
$applied = apply_midtrans_payment(
    (string) ($notification['order_id'] ?? ''),
    (string) ($notification['transaction_status'] ?? ''),
    (string) ($notification['fraud_status'] ?? ''),
    $gross,
    $notification
);

if (!$applied) {
    error_log('Midtrans notification rejected: ' . json_encode([
        'order_id' => $notification['order_id'] ?? null,
        'transaction_status' => $notification['transaction_status'] ?? null,
        'fraud_status' => $notification['fraud_status'] ?? null,
        'gross_amount' => $notification['gross_amount'] ?? null,
    ], JSON_UNESCAPED_UNICODE));
    http_response_code(422);
    header('Content-Type: application/json');
    echo json_encode(['status' => 'rejected']);
    exit;
}

http_response_code(200);
header('Content-Type: application/json');
echo json_encode(['status' => 'ok']);

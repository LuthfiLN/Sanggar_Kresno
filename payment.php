<?php

declare(strict_types=1);

require __DIR__ . '/config.php';
$user = require_login();

$orderId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$orderId) {
    header('Location: ' . app_url('orders.php'));
    exit;
}

$pdo = db();
$order = find_order_for_viewer((int) $orderId, (int) $user['id'], (string) $user['role']);

if (!$order) {
    set_flash('error', 'Pesanan tidak ditemukan.');
    header('Location: ' . app_url('orders.php'));
    exit;
}

$items = list_order_items((int) $orderId);

if ($order['payment_status'] === 'dp_paid' && (float) ($order['shipping_fee'] ?? 0) <= 0) {
    set_flash('error', 'Pelunasan belum tersedia. Tunggu ongkir disepakati admin.');
    header('Location: ' . app_url('order_detail.php?id=' . $orderId));
    exit;
}

if ($order['payment_status'] === 'paid') {
    set_flash('success', 'Pesanan ini sudah lunas.');
    header('Location: ' . app_url('order_detail.php?id=' . $orderId));
    exit;
}

$isDp = $order['payment_status'] === 'unpaid';
if (!$isDp && order_amount_due($order) < 1) {
    set_flash('error', 'Tidak ada sisa tagihan yang harus dilunasi.');
    header('Location: ' . app_url('order_detail.php?id=' . $orderId));
    exit;
}
$sisaPelunasan = max(0, (float) $order['total'] - (float) $order['dp_amount']);
if (!empty($order['shipping_fee'])) {
    $sisaPelunasan += (float) $order['shipping_fee'];
}
$amountToPay = order_amount_due($order);

$snapToken = '';
$snapError = '';
$forceNewSnap = isset($_GET['retry']) && (string) $_GET['retry'] !== '';
if (midtrans_configured() && $amountToPay >= 1) {
    try {
        $customerQuery = $pdo->prepare('SELECT name, email FROM users WHERE id = ?');
        $customerQuery->execute([(int) $order['user_id']]);
        $customer = $customerQuery->fetch() ?: [];
        $snap = midtrans_create_snap($order, $customer, $forceNewSnap);
        $snapToken = (string) ($snap['token'] ?? '');
    } catch (Throwable $e) {
        $paymentError = '[' . date('Y-m-d H:i:s') . '] ' . $e->getMessage() . PHP_EOL;
        error_log('Payment page Snap creation failed: ' . $e->getMessage());
        @file_put_contents(__DIR__ . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'payment-error.log', $paymentError, FILE_APPEND | LOCK_EX);
        $snapError = 'Pembayaran belum dapat dibuat. Buka storage/payment-error.log untuk melihat penyebabnya.';
    }
} elseif (!midtrans_configured()) {
    $snapError = 'Kunci Midtrans belum diatur.';
}

$orderCode = order_code($order);
$pageTitle = ($isDp ? 'Pembayaran DP' : 'Pelunasan') . ' - ' . $orderCode;
$currentNav = 'orders';
require __DIR__ . '/header.php';
?>
<main class="page-shell payment-page">
    <nav class="checkout-steps" aria-label="Tahap pemesanan">
        <span class="is-complete"><b>&#10003;</b> 1 Keranjang</span>
        <span class="is-complete"><b>&#10003;</b> 2 Data penerima</span>
        <span class="is-current"><b>3</b> <?= $isDp ? 'Pembayaran DP' : 'Pelunasan' ?></span>
    </nav>

    <div class="page-heading">
        <p class="eyebrow">PESANAN #<?= e($orderCode) ?></p>
        <h1>Selesaikan <?= $isDp ? 'DP kamu' : 'Pelunasan' ?></h1>
        <p>Pesanan tersimpan. Bayar
            <?= $isDp ? 'DP 50% untuk mengonfirmasi slot pre-order dapur kami.' : 'sisa tagihan agar pesanan dapat segera dikirim.' ?>
        </p>
    </div>

    <div class="payment-grid-layout">
        <div class="payment-main-col">
            <div class="panel payment-status-banner">
                <div class="pulse-indicator"></div>
                <div>
                    <strong>Status: Menunggu Pembayaran (Pending)</strong>
                    <small>Batas konfirmasi: <?= e(date('d M Y', strtotime($order['delivery_date'] ?? '+3 days'))) ?>,
                        18:00 WIB.</small>
                </div>
            </div>

            <section class="panel qris-box">
                <div class="qris-header">
                    <div class="qris-logo">
                        <span class="qris-badge">MIDTRANS</span>
                        <span class="qris-sub">QRIS, Virtual Account, e-Wallet</span>
                    </div>
                </div>

                <div class="qris-body">
                    <p class="qris-title-amount">TOTAL <?= $isDp ? 'DP' : 'PELUNASAN' ?> YANG DIBAYAR</p>
                    <h2 class="qris-nominal"><?= rupiah($amountToPay) ?></h2>

                    <?php if ($snapError !== ''): ?>
                        <p class="payment-note"><?= e($snapError) ?></p>
                        <a class="button button-dark button-large button-full"
                            href="<?= e(app_url('payment.php?id=' . (int) $orderId . '&retry=' . time())) ?>">
                            Coba lagi
                        </a>
                    <?php else: ?>
                        <ol class="payment-steps-list">
                            <li><span>01</span> Klik tombol bayar. Jendela Midtrans terbuka.</li>
                            <li><span>02</span> Pilih QRIS, Virtual Account, atau e-Wallet.</li>
                            <li><span>03</span> Bayar tepat <strong><?= rupiah($amountToPay) ?></strong>. Status berubah
                                setelah Midtrans mengonfirmasi.</li>
                        </ol>
                        <button type="button" id="pay-button" class="button button-dark button-large button-full">
                            Bayar <?= $isDp ? 'DP' : 'Pelunasan' ?>
                        </button>
                        <button type="button" id="retry-payment-button" class="button button-outline-dark button-full"
                            hidden>
                            Pilih metode pembayaran lain
                        </button>
                        <small class="qris-hint">Pembayaran diproses Midtrans. Jika gagal atau dibatalkan, pilih metode lain
                            tanpa membuat pesanan baru.</small>
                    <?php endif; ?>
                </div>
            </section>
        </div>

        <aside class="payment-aside-col">
            <section class="summary-panel">
                <h2>Ringkasan pesanan</h2>
                <p class="order-reference">Kode: <strong>#<?= e($orderCode) ?></strong> &middot; <?= count($items) ?>
                    menu</p>

                <div class="payment-items-preview">
                    <?php foreach ($items as $item): ?>
                        <div class="payment-item-row">
                            <span><?= e($item['product_name']) ?> &times; <?= (int) $item['quantity'] ?></span>
                            <span><?= rupiah((float) $item['price'] * (int) $item['quantity']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="summary-row">
                    <span>Subtotal produk</span>
                    <span><?= rupiah($order['total']) ?></span>
                </div>

                <?php if (!empty($order['shipping_fee'])): ?>
                    <div class="summary-row">
                        <span>Ongkir</span>
                        <span><?= rupiah($order['shipping_fee']) ?></span>
                    </div>
                    <div class="summary-row summary-total">
                        <span>Total pesanan</span>
                        <span><?= rupiah((float) $order['total'] + (float) $order['shipping_fee']) ?></span>
                    </div>
                <?php else: ?>
                    <div class="summary-row">
                        <span>Ongkir</span>
                        <span>Belum disepakati</span>
                    </div>
                    <div class="summary-row summary-total">
                        <span>Total pesanan</span>
                        <span><?= rupiah($order['total']) ?></span>
                    </div>
                <?php endif; ?>

                <div class="dp-highlight-card">
                    <div class="dp-badge"><?= $isDp ? 'Wajib di Awal' : 'Selesaikan Pembayaran' ?></div>
                    <div class="dp-row">
                        <strong><?= $isDp ? 'DP 50%' : 'Pelunasan' ?> &middot; Bayar sekarang</strong>
                        <b class="dp-val"><?= rupiah($amountToPay) ?></b>
                    </div>
                    <?php if ($isDp): ?>
                        <small>Sisa pelunasan selanjutnya: <?= rupiah($sisaPelunasan) ?>.</small>
                    <?php endif; ?>
                </div>
            </section>

            <section class="panel schedule-aside-panel">
                <h3>Jadwal pesanan</h3>
                <p class="schedule-date-highlight">
                    <?= e(date('l, d M Y', strtotime($order['delivery_date'] ?? '+3 days'))) ?>
                </p>
                <p class="schedule-address">
                    <strong>Penerima:</strong> <?= e($order['recipient_name']) ?> (<?= e($order['phone']) ?>)<br>
                    <strong>Tujuan:</strong> <?= e($order['address']) ?>
                </p>
                <p class="schedule-notice">
                    Pesanan
                    <?= $isDp ? 'mulai diproduksi setelah pembayaran DP terkonfirmasi' : 'akan dikirim setelah pembayaran lunas' ?>.
                </p>
                <a class="button button-outline button-full" href="<?= e(app_url('pesan.php')) ?>">
                    Hubungi Admin / Chat
                </a>
            </section>
        </aside>
    </div>
</main>

<?php if ($snapToken !== ''): ?>
    <script src="<?= e(midtrans_snap_js()) ?>" data-client-key="<?= e(midtrans_client_key()) ?>"></script>
    <script>
        document.getElementById('pay-button').addEventListener('click', function() {
            window.snap.pay(<?= json_encode($snapToken) ?>, {
                onSuccess: function() {
                    window.location.href =
                        <?= json_encode(app_url('order_detail.php?id=' . (int) $orderId)) ?>;
                },
                onPending: function() {
                    window.location.href =
                        <?= json_encode(app_url('order_detail.php?id=' . (int) $orderId)) ?>;
                },
                onError: function() {
                    document.getElementById('retry-payment-button').hidden = false;
                    alert('Pembayaran gagal diproses Midtrans. Pilih metode pembayaran lain.');
                },
                onClose: function() {
                    document.getElementById('retry-payment-button').hidden = false;
                }
            });
        });
        document.getElementById('retry-payment-button').addEventListener('click', function() {
            window.location.href = <?= json_encode(app_url('payment.php?id=' . (int) $orderId . '&retry=' . time())) ?>;
        });
    </script>
<?php endif; ?>

<?php require __DIR__ . '/footer.php'; ?>
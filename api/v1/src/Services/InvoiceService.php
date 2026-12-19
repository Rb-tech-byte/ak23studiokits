<?php
declare(strict_types=1);

namespace App\Api\V1\Services;

use PDO;

/**
 * Enterprise Multi-Format Invoice & Receipt Rendering Engine
 * Generates branded A4 PDF-ready invoices and 80mm POS thermal receipts.
 */
class InvoiceService
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Ensures an invoice number exists for the order, generating one if absent.
     */
    public function ensureInvoiceNumber(array &$order): string
    {
        if (!empty($order['invoice_number'])) {
            return (string)$order['invoice_number'];
        }

        $orderDate = $order['created_at'] ?? date('Y-m-d H:i:s');
        $year = date('Y', strtotime($orderDate));
        $prefix = "INV-{$year}-";

        $stmt = $this->db->prepare("
            SELECT invoice_number FROM orders 
            WHERE invoice_number LIKE ? 
            ORDER BY invoice_number DESC LIMIT 1
        ");
        $stmt->execute([$prefix . '%']);
        $last = $stmt->fetch(PDO::FETCH_ASSOC);

        $nextNum = 1;
        if ($last && !empty($last['invoice_number'])) {
            $lastNum = (int)substr((string)$last['invoice_number'], -6);
            $nextNum = $lastNum + 1;
        }

        $invoiceNumber = $prefix . str_pad((string)$nextNum, 6, '0', STR_PAD_LEFT);
        $upd = $this->db->prepare("UPDATE orders SET invoice_number = ?, invoice_generated_at = NOW() WHERE id = ?");
        $upd->execute([$invoiceNumber, $order['id']]);

        $order['invoice_number'] = $invoiceNumber;
        return $invoiceNumber;
    }

    /**
     * Formats currency string with appropriate symbol and formatting.
     */
    public function formatCurrency(float $priceUsd, ?float $priceTzs = null, string $currency = 'TZS', float $exchangeRate = 2500.0): string
    {
        if ($currency === 'USD') {
            if ($priceTzs !== null && $priceTzs > 0) {
                return '$' . number_format($priceTzs / $exchangeRate, 2);
            }
            return '$' . number_format($priceUsd, 2);
        }

        $amount = ($priceTzs !== null && $priceTzs > 0) ? $priceTzs : ($priceUsd * $exchangeRate);
        return 'TSH ' . number_format($amount, 0);
    }

    /**
     * Renders complete invoice HTML (branded A4 or thermal POS receipt).
     */
    public function renderHtml(array $order, array $items, array $settings, string $format = 'branded'): string
    {
        $siteName = $settings['site_name'] ?? 'AK23 Studio Kits';
        $siteAddress = $settings['site_address'] ?? 'Dar es Salaam, Tanzania';
        $sitePhone = $settings['site_phone'] ?? '+255 700 000 000';
        $siteEmail = $settings['site_email'] ?? 'support@ak23studiokits.com';
        $traTin = $settings['tra_tin'] ?? '123-456-789';
        $traVrn = $settings['tra_vrn'] ?? '40056789X';
        $taxRate = (float)($settings['tax_rate_percent'] ?? 18);
        $exchangeRate = (float)($settings['exchange_rate'] ?? 2500.0);
        $currency = strtoupper((string)($order['currency'] ?? 'TZS'));

        $invoiceNumber = $order['invoice_number'] ?? 'INV-' . ($order['order_number'] ?? $order['id']);
        $orderNumber = $order['order_number'] ?? $order['id'];
        $orderDate = !empty($order['created_at']) ? date('M d, Y - H:i', strtotime($order['created_at'])) : date('M d, Y - H:i');

        $customerName = htmlspecialchars((string)($order['customer_name'] ?? $order['full_name'] ?? 'Valued Customer'), ENT_QUOTES, 'UTF-8');
        $customerEmail = htmlspecialchars((string)($order['email'] ?? $order['billing_email'] ?? ''), ENT_QUOTES, 'UTF-8');
        $customerPhone = htmlspecialchars((string)($order['phone'] ?? $order['phone_number'] ?? ''), ENT_QUOTES, 'UTF-8');
        $paymentMethod = strtoupper((string)($order['payment_method'] ?? 'Online Payment'));
        $paymentStatus = strtoupper((string)($order['payment_status'] ?? 'Completed'));

        $subtotalFormatted = $this->formatCurrency((float)($order['subtotal_usd'] ?? 0), (float)($order['subtotal_tzs'] ?? 0), $currency, $exchangeRate);
        $totalFormatted = $this->formatCurrency((float)($order['total_usd'] ?? 0), (float)($order['total_tzs'] ?? 0), $currency, $exchangeRate);
        $discountFormatted = $this->formatCurrency((float)($order['discount_usd'] ?? 0), (float)($order['discount_tzs'] ?? 0), $currency, $exchangeRate);
        $taxFormatted = $this->formatCurrency((float)($order['tax_usd'] ?? 0), (float)($order['tax_tzs'] ?? 0), $currency, $exchangeRate);

        $siteUrl = defined('SITE_URL') ? rtrim(SITE_URL, '/') : '';
        $logoUrl = !empty($settings['site_logo']) ? (str_starts_with($settings['site_logo'], 'http') ? $settings['site_logo'] : "{$siteUrl}/" . ltrim($settings['site_logo'], '/')) : "{$siteUrl}/logo.png";

        ob_start();
        ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice #<?= htmlspecialchars($orderNumber, ENT_QUOTES, 'UTF-8') ?> - <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?></title>
    <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=JetBrains+Mono:wght@400;500;700&display=swap');
        :root {
            --primary-amber: #F59E0B;
            --primary-black: #0F172A;
            --bg-body: #f8fafc;
            --text-main: #1e293b;
            --text-light: #64748b;
            --border-soft: #e2e8f0;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Inter', sans-serif; color: var(--text-main); line-height: 1.6; background: var(--bg-body); -webkit-print-color-adjust: exact; }
        .action-toolbar {
            position: fixed; top: 20px; left: 50%; transform: translateX(-50%); z-index: 9999;
            background: rgba(255, 255, 255, 0.95); backdrop-filter: blur(12px);
            padding: 8px 18px; border-radius: 50px; box-shadow: 0 10px 30px rgba(0,0,0,0.12);
            border: 1px solid rgba(0,0,0,0.06); display: flex; gap: 12px; align-items: center;
        }
        .toolbar-btn {
            padding: 8px 16px; border-radius: 30px; border: none; font-weight: 700; font-size: 13px;
            cursor: pointer; display: flex; align-items: center; gap: 8px; transition: 0.2s; text-decoration: none; color: #333;
        }
        .toolbar-btn.active { background: var(--primary-amber); color: white; box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3); }
        .toolbar-btn:not(.active):hover { background: rgba(0,0,0,0.06); }
        .btn-print { background: #0f172a; color: #fff !important; }

        /* BRANDED FORMAT */
        <?php if ($format === 'branded'): ?>
        .page-container {
            width: 210mm; min-height: 297mm; margin: 80px auto; background: white; padding: 25mm;
            box-shadow: 0 0 60px rgba(0,0,0,0.06); position: relative; border-radius: 8px;
        }
        .inv-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 35px; border-bottom: 2px solid var(--border-soft); padding-bottom: 25px; }
        .inv-logo-area h1 { font-size: 24px; font-weight: 900; color: var(--primary-black); letter-spacing: -0.5px; }
        .inv-meta-right { text-align: right; }
        .inv-num-badge { display: inline-block; background: #FEF3C7; color: #92400E; font-family: 'JetBrains Mono', monospace; font-size: 13px; font-weight: 700; padding: 4px 12px; border-radius: 6px; margin-bottom: 6px; }
        .inv-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 30px; margin-bottom: 35px; }
        .card-box { background: #F8FAFC; padding: 20px; border-radius: 8px; border: 1px solid var(--border-soft); }
        .card-box h3 { font-size: 12px; text-transform: uppercase; color: var(--text-light); letter-spacing: 1px; margin-bottom: 10px; }
        .card-box p { font-size: 14px; margin-bottom: 4px; }
        .items-table { width: 100%; border-collapse: collapse; margin-bottom: 30px; }
        .items-table th { background: #0F172A; color: white; padding: 12px 16px; font-size: 12px; text-transform: uppercase; text-align: left; }
        .items-table th:last-child { text-align: right; }
        .items-table td { padding: 14px 16px; border-bottom: 1px solid var(--border-soft); font-size: 14px; }
        .items-table td:last-child { text-align: right; font-weight: 600; }
        .totals-section { display: flex; justify-content: flex-end; margin-bottom: 40px; }
        .totals-box { width: 320px; }
        .tot-row { display: flex; justify-content: space-between; padding: 8px 0; font-size: 14px; color: var(--text-light); }
        .tot-row.grand { border-top: 2px solid var(--primary-black); color: var(--primary-black); font-size: 18px; font-weight: 800; padding-top: 12px; }
        .inv-footer { border-top: 1px dashed var(--border-soft); padding-top: 20px; font-size: 12px; color: var(--text-light); text-align: center; }
        <?php else: ?>
        /* THERMAL 80mm RECEIPT */
        .receipt-container {
            width: 80mm; margin: 80px auto; background: white; padding: 6mm;
            font-family: 'JetBrains Mono', monospace; font-size: 11px; line-height: 1.4;
            box-shadow: 0 0 40px rgba(0,0,0,0.08); border-radius: 4px;
        }
        .rec-header { text-align: center; border-bottom: 1px dashed #000; padding-bottom: 10px; margin-bottom: 10px; }
        .rec-header h2 { font-size: 16px; font-weight: 800; margin-bottom: 4px; }
        .rec-items { border-bottom: 1px dashed #000; padding-bottom: 10px; margin-bottom: 10px; }
        .rec-item { margin-bottom: 8px; }
        .rec-item-title { font-weight: 700; }
        .rec-item-math { display: flex; justify-content: space-between; font-size: 10px; }
        .rec-totals { border-bottom: 1px dashed #000; padding-bottom: 10px; margin-bottom: 10px; }
        .rec-tot-line { display: flex; justify-content: space-between; margin-bottom: 4px; }
        .rec-tot-line.grand { font-size: 13px; font-weight: 800; border-top: 1px solid #000; padding-top: 4px; margin-top: 4px; }
        .rec-footer { text-align: center; font-size: 10px; }
        <?php endif; ?>

        @media print {
            .action-toolbar { display: none !important; }
            body { background: white !important; }
            .page-container, .receipt-container { margin: 0 !important; box-shadow: none !important; width: 100% !important; padding: 0 !important; }
        }
    </style>
</head>
<body>

    <div class="action-toolbar">
        <a href="?format=branded" class="toolbar-btn <?= $format === 'branded' ? 'active' : '' ?>">
            <i class='bx bx-file'></i> Branded A4
        </a>
        <a href="?format=thermal" class="toolbar-btn <?= $format === 'thermal' ? 'active' : '' ?>">
            <i class='bx bx-receipt'></i> 80mm POS Receipt
        </a>
        <button onclick="window.print()" class="toolbar-btn btn-print">
            <i class='bx bx-printer'></i> Print
        </button>
        <button onclick="downloadPDF()" class="toolbar-btn">
            <i class='bx bxs-file-pdf'></i> PDF
        </button>
    </div>

    <?php if ($format === 'branded'): ?>
    <div class="page-container">
        <div class="inv-header">
            <div class="inv-logo-area">
                <h1><?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?></h1>
                <p style="color: var(--text-light); font-size: 13px;"><?= htmlspecialchars($siteAddress, ENT_QUOTES, 'UTF-8') ?></p>
                <p style="color: var(--text-light); font-size: 13px;"><?= htmlspecialchars($sitePhone, ENT_QUOTES, 'UTF-8') ?> | <?= htmlspecialchars($siteEmail, ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <div class="inv-meta-right">
                <div class="inv-num-badge"><?= htmlspecialchars($invoiceNumber, ENT_QUOTES, 'UTF-8') ?></div>
                <p style="font-size: 13px; color: var(--text-light);">Order: <strong>#<?= htmlspecialchars($orderNumber, ENT_QUOTES, 'UTF-8') ?></strong></p>
                <p style="font-size: 13px; color: var(--text-light);">Date: <?= htmlspecialchars($orderDate, ENT_QUOTES, 'UTF-8') ?></p>
                <p style="font-size: 13px; color: #16A34A; font-weight: 700;">Status: <?= htmlspecialchars($paymentStatus, ENT_QUOTES, 'UTF-8') ?></p>
            </div>
        </div>

        <div class="inv-grid">
            <div class="card-box">
                <h3>Billed To</h3>
                <p><strong><?= $customerName ?></strong></p>
                <?php if ($customerEmail): ?><p><?= $customerEmail ?></p><?php endif; ?>
                <?php if ($customerPhone): ?><p><?= $customerPhone ?></p><?php endif; ?>
            </div>
            <div class="card-box">
                <h3>Payment Details</h3>
                <p>Gateway: <strong><?= $paymentMethod ?></strong></p>
                <p>Currency: <strong><?= $currency ?></strong></p>
                <p>TIN: <?= htmlspecialchars($traTin, ENT_QUOTES, 'UTF-8') ?> | VRN: <?= htmlspecialchars($traVrn, ENT_QUOTES, 'UTF-8') ?></p>
            </div>
        </div>

        <table class="items-table">
            <thead>
                <tr>
                    <th>Item Description</th>
                    <th>Qty</th>
                    <th>Unit Price</th>
                    <th>Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): 
                    $itemName = htmlspecialchars((string)($item['product_name'] ?? $item['name'] ?? 'Studio Sound Kit'), ENT_QUOTES, 'UTF-8');
                    $qty = (int)($item['quantity'] ?? 1);
                    $priceUsd = (float)($item['price_usd'] ?? $item['price'] ?? 0);
                    $priceTzs = (float)($item['price_tzs'] ?? 0);
                    $unitPriceFormatted = $this->formatCurrency($priceUsd, $priceTzs, $currency, $exchangeRate);
                    $lineTotalFormatted = $this->formatCurrency($priceUsd * $qty, $priceTzs > 0 ? ($priceTzs * $qty) : null, $currency, $exchangeRate);
                ?>
                <tr>
                    <td><strong><?= $itemName ?></strong></td>
                    <td><?= $qty ?></td>
                    <td><?= $unitPriceFormatted ?></td>
                    <td><?= $lineTotalFormatted ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="totals-section">
            <div class="totals-box">
                <div class="tot-row"><span>Subtotal</span> <span><?= $subtotalFormatted ?></span></div>
                <?php if (!empty($order['discount_usd']) || !empty($order['discount_tzs'])): ?>
                <div class="tot-row" style="color: #DC2626;"><span>Discount</span> <span>-<?= $discountFormatted ?></span></div>
                <?php endif; ?>
                <?php if (!empty($order['tax_usd']) || !empty($order['tax_tzs'])): ?>
                <div class="tot-row"><span>VAT (<?= $taxRate ?>%)</span> <span><?= $taxFormatted ?></span></div>
                <?php endif; ?>
                <div class="tot-row grand"><span>Total Due</span> <span><?= $totalFormatted ?></span></div>
            </div>
        </div>

        <div class="inv-footer">
            <p>Thank you for choosing <?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>! This invoice serves as proof of payment.</p>
        </div>
    </div>
    <?php else: ?>
    <div class="receipt-container">
        <div class="rec-header">
            <h2><?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?></h2>
            <p><?= htmlspecialchars($siteAddress, ENT_QUOTES, 'UTF-8') ?></p>
            <p><?= htmlspecialchars($sitePhone, ENT_QUOTES, 'UTF-8') ?></p>
            <p style="margin-top: 6px;">TIN: <?= htmlspecialchars($traTin, ENT_QUOTES, 'UTF-8') ?> | VRN: <?= htmlspecialchars($traVrn, ENT_QUOTES, 'UTF-8') ?></p>
            <p><strong>RCPT: <?= htmlspecialchars($invoiceNumber, ENT_QUOTES, 'UTF-8') ?></strong></p>
            <p><?= htmlspecialchars($orderDate, ENT_QUOTES, 'UTF-8') ?></p>
        </div>

        <div class="rec-items">
            <?php foreach ($items as $item): 
                $itemName = htmlspecialchars((string)($item['product_name'] ?? $item['name'] ?? 'Kit Item'), ENT_QUOTES, 'UTF-8');
                $qty = (int)($item['quantity'] ?? 1);
                $priceUsd = (float)($item['price_usd'] ?? $item['price'] ?? 0);
                $priceTzs = (float)($item['price_tzs'] ?? 0);
                $lineTotalFormatted = $this->formatCurrency($priceUsd * $qty, $priceTzs > 0 ? ($priceTzs * $qty) : null, $currency, $exchangeRate);
            ?>
            <div class="rec-item">
                <div class="rec-item-title"><?= $itemName ?></div>
                <div class="rec-item-math">
                    <span><?= $qty ?> x <?= $this->formatCurrency($priceUsd, $priceTzs, $currency, $exchangeRate) ?></span>
                    <span><?= $lineTotalFormatted ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="rec-totals">
            <div class="rec-tot-line"><span>SUBTOTAL</span> <span><?= $subtotalFormatted ?></span></div>
            <?php if (!empty($order['discount_usd']) || !empty($order['discount_tzs'])): ?>
            <div class="rec-tot-line"><span>DISCOUNT</span> <span>-<?= $discountFormatted ?></span></div>
            <?php endif; ?>
            <div class="rec-tot-line grand"><span>TOTAL</span> <span><?= $totalFormatted ?></span></div>
            <div class="rec-tot-line" style="font-size: 10px; margin-top: 4px;"><span>PAYMENT</span> <span><?= $paymentMethod ?></span></div>
        </div>

        <div class="rec-footer">
            <p>*** FISCAL RECEIPT ***</p>
            <p>THANK YOU FOR YOUR PURCHASE!</p>
        </div>
    </div>
    <?php endif; ?>

    <script>
        function downloadPDF() {
            const el = document.querySelector('.page-container') || document.querySelector('.receipt-container');
            const opt = {
                margin: 0,
                filename: 'Invoice_<?= htmlspecialchars($orderNumber, ENT_QUOTES, 'UTF-8') ?>.pdf',
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { scale: 2, useCORS: true, backgroundColor: '#ffffff' },
                jsPDF: { unit: 'mm', format: '<?= $format === "thermal" ? [80, 200] : "a4" ?>', orientation: 'portrait' }
            };
            html2pdf().set(opt).from(el).save();
        }
    </script>
</body>
</html>
        <?php
        return (string)ob_get_clean();
    }
}

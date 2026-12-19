<?php
declare(strict_types=1);

namespace App\Api\V1\Controllers;

use App\Api\V1\Database\Database;
use App\Api\V1\Http\Request;
use App\Api\V1\Http\Response;
use App\Api\V1\Services\WebhookDispatcher;
use PDO;

/**
 * Growth & Affiliate Partner Program CRUD Controller
 * Manages partner enrollment, referral metrics, commission tracking, and payout requests.
 */
class AffiliateController
{
    private PDO $db;
    private WebhookDispatcher $webhookDispatcher;

    public function __construct(?PDO $db = null, ?WebhookDispatcher $webhookDispatcher = null)
    {
        $this->db = $db ?? Database::getConnection();
        $this->webhookDispatcher = $webhookDispatcher ?? new WebhookDispatcher($this->db);
    }

    private function getSiteUrl(): string
    {
        if (defined('SITE_URL') && !empty(SITE_URL)) {
            return rtrim(SITE_URL, '/');
        }
        if (isset($_SERVER['HTTP_HOST'])) {
            $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ? 'https' : 'http';
            return "{$proto}://{$_SERVER['HTTP_HOST']}";
        }
        return 'https://ak23studiokits.com';
    }


    /**
     * GET /api/v1/affiliate & /api/v1/dashboard/affiliate
     * Returns full affiliate profile, performance metrics, conversion trends, and payout settings.
     */
    public function getProfile(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];

        $stmt = $this->db->prepare("
            SELECT a.*, t.name as tier_name, t.commission_rate as tier_rate, t.sales_required as tier_sales_req
            FROM affiliates a
            LEFT JOIN affiliate_tiers t ON a.tier_id = t.id
            WHERE a.user_id = :uid
            LIMIT 1
        ");
        $stmt->execute([':uid' => $userId]);
        $affiliate = $stmt->fetch();

        if (!$affiliate) {
            $tiers = $this->db->query("SELECT id, name, commission_rate, sales_required, description FROM affiliate_tiers ORDER BY sales_required ASC")->fetchAll();
            return Response::json([
                'status' => 'success',
                'data'   => [
                    'is_affiliate'    => false,
                    'message'         => 'User is not currently enrolled in the affiliate program.',
                    'available_tiers' => array_map(function (array $t): array {
                        $t['commission_rate'] = (float)$t['commission_rate'];
                        $t['sales_required'] = (int)$t['sales_required'];
                        return $t;
                    }, $tiers),
                ]
            ]);
        }

        $affId = (string)$affiliate['id'];

        // Next tier progress
        $nextTierStmt = $this->db->prepare("
            SELECT name, sales_required, commission_rate 
            FROM affiliate_tiers 
            WHERE sales_required > :sales 
            ORDER BY sales_required ASC 
            LIMIT 1
        ");
        $nextTierStmt->execute([':sales' => (int)$affiliate['total_sales']]);
        $nextTier = $nextTierStmt->fetch();

        $totalSales = (int)$affiliate['total_sales'];
        $nextTierSales = $nextTier ? (int)$nextTier['sales_required'] : $totalSales;
        $progressToNext = $nextTierSales > 0 ? min(100, (int)round(($totalSales / $nextTierSales) * 100)) : 100;

        // Recent referrals
        $refStmt = $this->db->prepare("
            SELECT id, ip_address, landing_page, converted, created_at 
            FROM affiliate_referrals 
            WHERE affiliate_id = :aff_id 
            ORDER BY created_at DESC 
            LIMIT 10
        ");
        $refStmt->execute([':aff_id' => $affId]);
        $recentReferrals = $refStmt->fetchAll();

        // Recent commission sales
        $salesStmt = $this->db->prepare("
            SELECT s.id, s.order_id, s.product_name, s.order_amount, s.commission_amount, s.status, s.created_at, o.order_number
            FROM affiliate_sales s
            LEFT JOIN orders o ON s.order_id = o.id
            WHERE s.affiliate_id = :aff_id
            ORDER BY s.created_at DESC
            LIMIT 10
        ");
        $salesStmt->execute([':aff_id' => $affId]);
        $recentSales = $salesStmt->fetchAll();

        // Payout history
        $payoutStmt = $this->db->prepare("
            SELECT id, amount, method, status, requested_at, completed_at, transaction_reference 
            FROM affiliate_payouts 
            WHERE affiliate_id = :aff_id 
            ORDER BY requested_at DESC 
            LIMIT 5
        ");
        $payoutStmt->execute([':aff_id' => $affId]);
        $recentPayouts = $payoutStmt->fetchAll();

        $totalClicks = (int)$affiliate['total_clicks'];
        $conversionRate = $totalClicks > 0 ? round(($totalSales / $totalClicks) * 100, 2) : 0.00;

        $payoutDetails = null;
        if (!empty($affiliate['payout_details'])) {
            $payoutDetails = json_decode((string)$affiliate['payout_details'], true) ?: $affiliate['payout_details'];
        }

        return Response::json([
            'status' => 'success',
            'data'   => [
                'is_affiliate'    => true,
                'id'              => $affiliate['id'],
                'user_id'         => $affiliate['user_id'],
                'affiliate_code'  => $affiliate['affiliate_code'],
                'referral_url'    => "{$this->getSiteUrl()}/?ref={$affiliate['affiliate_code']}",
                'status'          => $affiliate['status'],
                'tier'            => [
                    'name'            => $affiliate['tier_name'] ?? 'Starter Affiliate',
                    'commission_rate' => (float)($affiliate['tier_rate'] ?? 20.00),
                    'next_tier'       => $nextTier ? $nextTier['name'] : 'Maximum Tier (Elite)',
                    'progress'        => $progressToNext,
                ],
                'balances' => [
                    'total_earnings' => (float)$affiliate['total_earnings'],
                    'amount_pending' => (float)$affiliate['amount_pending'],
                    'amount_paid'    => (float)$affiliate['amount_paid'],
                    'currency'       => 'USD',
                ],
                'metrics' => [
                    'total_clicks'    => $totalClicks,
                    'total_sales'     => $totalSales,
                    'conversion_rate' => $conversionRate,
                ],
                'payout_settings' => [
                    'method'  => $affiliate['payout_method'] ?? 'mpesa',
                    'details' => $payoutDetails,
                ],
                'recent_referrals' => $recentReferrals,
                'recent_sales'     => array_map(function (array $s): array {
                    $s['order_amount'] = (float)$s['order_amount'];
                    $s['commission_amount'] = (float)$s['commission_amount'];
                    return $s;
                }, $recentSales),
                'recent_payouts'   => array_map(function (array $p): array {
                    $p['amount'] = (float)$p['amount'];
                    return $p;
                }, $recentPayouts),
            ]
        ]);
    }

    /**
     * POST /api/v1/affiliate
     * Enrolls the authenticated user into the affiliate partner program.
     */
    public function activate(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];

        // Check if already an affiliate
        $stmt = $this->db->prepare("SELECT id, affiliate_code, status FROM affiliates WHERE user_id = :uid LIMIT 1");
        $stmt->execute([':uid' => $userId]);
        $existing = $stmt->fetch();

        if ($existing) {
            return Response::error(
                'already_affiliate',
                "User is already enrolled as an affiliate with code {$existing['affiliate_code']}.",
                409,
                ['affiliate_code' => $existing['affiliate_code']]
            );
        }

        // Generate unique affiliate code
        $baseCode = 'AK23-' . strtoupper(substr(md5($userId . (string)time()), 0, 8));
        $affCode = $baseCode;
        $counter = 1;
        while (true) {
            $chk = $this->db->prepare("SELECT id FROM affiliates WHERE affiliate_code = :code LIMIT 1");
            $chk->execute([':code' => $affCode]);
            if (!$chk->fetch()) {
                break;
            }
            $affCode = 'AK23-' . strtoupper(substr(md5($userId . (string)time() . (string)$counter), 0, 8));
            $counter++;
        }

        $affId = 'aff_' . bin2hex(random_bytes(8));
        $payoutMethod = (string)($request->getBodyParam('payout_method') ?? 'mpesa');
        $payoutDetails = $request->getBodyParam('payout_details');
        $payoutDetailsJson = is_array($payoutDetails) ? json_encode($payoutDetails) : (string)$payoutDetails;

        $insertStmt = $this->db->prepare("
            INSERT INTO affiliates (
                id, user_id, affiliate_code, tier_id, status, total_earnings,
                amount_pending, amount_paid, total_clicks, total_sales,
                payout_method, payout_details, created_at, updated_at
            ) VALUES (
                :id, :uid, :code, 1, 'active', 0.00,
                0.00, 0.00, 0, 0,
                :method, :details, NOW(), NOW()
            )
        ");
        $insertStmt->execute([
            ':id'      => $affId,
            ':uid'     => $userId,
            ':code'    => $affCode,
            ':method'  => $payoutMethod,
            ':details' => $payoutDetailsJson,
        ]);

        // Flag user as creator / partner
        $this->db->prepare("UPDATE users SET is_creator = 1, updated_at = NOW() WHERE id = :id")->execute([':id' => $userId]);

        $this->webhookDispatcher->dispatch('affiliate.activated', [
            'affiliate_id'   => $affId,
            'user_id'        => $userId,
            'affiliate_code' => $affCode,
            'email'          => $user['email'],
        ]);

        return Response::json([
            'status'  => 'success',
            'message' => 'Affiliate partner account activated successfully.',
            'data'    => [
                'id'             => $affId,
                'user_id'        => $userId,
                'affiliate_code' => $affCode,
                'referral_url'   => "{$this->getSiteUrl()}/?ref={$affCode}",
                'tier'           => 'Starter Affiliate (20% Commission)',
                'status'         => 'active',
                'payout_method'  => $payoutMethod,
                'created_at'     => date('Y-m-d H:i:s'),
            ]
        ], 201);
    }

    /**
     * PATCH /api/v1/affiliate
     * Updates affiliate payout method, payment phone/account, and notification settings.
     */
    public function update(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];

        $stmt = $this->db->prepare("SELECT * FROM affiliates WHERE user_id = :uid LIMIT 1");
        $stmt->execute([':uid' => $userId]);
        $affiliate = $stmt->fetch();

        if (!$affiliate) {
            return Response::error('affiliate_not_found', 'No affiliate record found for this user.', 404);
        }

        $affId = (string)$affiliate['id'];
        $fields = [];
        $params = [':id' => $affId];

        if ($request->getBodyParam('payout_method') !== null) {
            $method = strtolower(trim((string)$request->getBodyParam('payout_method')));
            if (!in_array($method, ['mpesa', 'airtel_money', 'bank_transfer', 'paypal'], true)) {
                return Response::error('invalid_payout_method', 'Payout method must be mpesa, airtel_money, bank_transfer, or paypal.', 422);
            }
            $fields[] = "payout_method = :method";
            $params[':method'] = $method;
        }

        if ($request->getBodyParam('payout_details') !== null) {
            $details = $request->getBodyParam('payout_details');
            $fields[] = "payout_details = :details";
            $params[':details'] = is_array($details) ? json_encode($details) : (string)$details;
        }

        if (empty($fields)) {
            return Response::error('empty_payload', 'No valid payout fields provided to update.', 400);
        }

        $fields[] = "updated_at = NOW()";
        $sql = "UPDATE affiliates SET " . implode(", ", $fields) . " WHERE id = :id";
        $this->db->prepare($sql)->execute($params);

        $refreshed = $this->db->prepare("SELECT * FROM affiliates WHERE id = :id LIMIT 1");
        $refreshed->execute([':id' => $affId]);
        $updated = $refreshed->fetch();

        $this->webhookDispatcher->dispatch('affiliate.updated', [
            'affiliate_id'   => $affId,
            'user_id'        => $userId,
            'payout_method'  => $updated['payout_method'],
        ]);

        return Response::json([
            'status'  => 'success',
            'message' => 'Affiliate payout settings updated successfully.',
            'data'    => [
                'id'             => $updated['id'],
                'affiliate_code' => $updated['affiliate_code'],
                'payout_method'  => $updated['payout_method'],
                'payout_details' => json_decode((string)$updated['payout_details'], true) ?: $updated['payout_details'],
                'status'         => $updated['status'],
                'updated_at'     => $updated['updated_at'],
            ]
        ]);
    }

    /**
     * POST /api/v1/affiliate/payout
     * Requests a withdrawal payout of accrued pending commission earnings.
     */
    public function requestPayout(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];
        $amount = (float)($request->getBodyParam('amount') ?? 0);
        $method = trim((string)($request->getBodyParam('payout_method') ?? ''));
        $details = $request->getBodyParam('payout_details');

        if ($amount <= 0) {
            return Response::error('validation_error', 'Payout amount must be greater than zero.', 422);
        }

        $minPayout = 10.00; // Minimum $10 payout threshold
        if ($amount < $minPayout) {
            return Response::error(
                'min_payout_threshold',
                "Minimum payout request amount is \${$minPayout} USD.",
                422,
                ['min_amount' => $minPayout, 'requested_amount' => $amount]
            );
        }

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare("SELECT * FROM affiliates WHERE user_id = :uid FOR UPDATE");
            $stmt->execute([':uid' => $userId]);
            $affiliate = $stmt->fetch();

            if (!$affiliate) {
                $this->db->rollBack();
                return Response::error('affiliate_not_found', 'Affiliate profile not found.', 404);
            }

            $pendingBalance = (float)$affiliate['amount_pending'];
            if ($amount > $pendingBalance) {
                $this->db->rollBack();
                return Response::error(
                    'insufficient_balance',
                    "Requested payout amount of \${$amount} exceeds available pending balance of \${$pendingBalance}.",
                    409,
                    ['pending_balance' => $pendingBalance, 'requested_amount' => $amount]
                );
            }

            $payoutId = 'pay_' . bin2hex(random_bytes(8));
            $payoutMethod = !empty($method) ? $method : ($affiliate['payout_method'] ?? 'mpesa');
            $payoutDetailsStr = !empty($details)
                ? (is_array($details) ? json_encode($details) : (string)$details)
                : ($affiliate['payout_details'] ?? 'Default payout details');

            // 1. Insert payout record
            $insPayout = $this->db->prepare("
                INSERT INTO affiliate_payouts (
                    id, affiliate_id, amount, method, payout_details, status, requested_at
                ) VALUES (
                    :id, :aff_id, :amount, :method, :details, 'pending', NOW()
                )
            ");
            $insPayout->execute([
                ':id'      => $payoutId,
                ':aff_id'  => $affiliate['id'],
                ':amount'  => $amount,
                ':method'  => $payoutMethod,
                ':details' => $payoutDetailsStr,
            ]);

            // 2. Deduct from amount_pending and add to amount_paid
            $newPending = $pendingBalance - $amount;
            $newPaid = (float)$affiliate['amount_paid'] + $amount;

            $updAff = $this->db->prepare("
                UPDATE affiliates 
                SET amount_pending = :new_pending, amount_paid = :new_paid, updated_at = NOW() 
                WHERE id = :id
            ");
            $updAff->execute([
                ':new_pending' => $newPending,
                ':new_paid'    => $newPaid,
                ':id'          => $affiliate['id'],
            ]);

            $this->db->commit();

            $this->webhookDispatcher->dispatch('affiliate.payout_requested', [
                'payout_id'        => $payoutId,
                'affiliate_id'     => $affiliate['id'],
                'user_id'          => $userId,
                'amount'           => $amount,
                'payout_method'    => $payoutMethod,
                'remaining_balance'=> $newPending,
            ]);

            return Response::json([
                'status'  => 'success',
                'message' => 'Payout request submitted successfully and queued for processing.',
                'data'    => [
                    'payout_id'         => $payoutId,
                    'amount'            => $amount,
                    'payout_method'     => $payoutMethod,
                    'status'            => 'pending',
                    'remaining_pending' => $newPending,
                    'requested_at'      => date('Y-m-d H:i:s'),
                ]
            ], 201);
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return Response::error('payout_request_failed', $e->getMessage(), 500);
        }
    }

    /**
     * DELETE /api/v1/affiliate
     * Suspends / deactivates the user affiliate account.
     */
    public function deactivate(Request $request): Response
    {
        $user = $this->resolveAuthenticatedUser($request, $errorResponse);
        if ($user === null) {
            return $errorResponse;
        }

        $userId = (string)$user['id'];

        $stmt = $this->db->prepare("SELECT id, affiliate_code FROM affiliates WHERE user_id = :uid LIMIT 1");
        $stmt->execute([':uid' => $userId]);
        $affiliate = $stmt->fetch();

        if (!$affiliate) {
            return Response::error('affiliate_not_found', 'Affiliate record not found for this user.', 404);
        }

        $this->db->prepare("UPDATE affiliates SET status = 'suspended', updated_at = NOW() WHERE id = :id")
            ->execute([':id' => $affiliate['id']]);

        $this->webhookDispatcher->dispatch('affiliate.suspended', [
            'affiliate_id'   => $affiliate['id'],
            'user_id'        => $userId,
            'affiliate_code' => $affiliate['affiliate_code'],
        ]);

        return Response::json([
            'status'  => 'success',
            'message' => "Affiliate account {$affiliate['affiliate_code']} has been suspended.",
            'data'    => [
                'id'     => $affiliate['id'],
                'status' => 'suspended',
            ]
        ]);
    }

    /**
     * Resolves authenticated user from JWT claims, session, cookie token, or delegated headers
     */
    private function resolveAuthenticatedUser(Request $request, ?Response &$errorResponse): ?array
    {
        $identifier = null;
        $column = 'id';

        // 1. Check jwt_claims attribute set by JwtAuthMiddleware
        $claims = $request->getAttribute('jwt_claims');
        if (is_array($claims)) {
            if (!empty($claims['sub'])) {
                $identifier = (string)$claims['sub'];
                $column = 'id';
            } elseif (!empty($claims['user_id'])) {
                $identifier = (string)$claims['user_id'];
                $column = 'id';
            } elseif (!empty($claims['email'])) {
                $identifier = (string)$claims['email'];
                $column = 'email';
            }
        }

        // 2. Check Authorization Bearer header directly
        if ($identifier === null) {
            $authHeader = $request->getHeader('Authorization') ?? $request->getHeader('authorization');
            if (!empty($authHeader) && preg_match('/^Bearer\s+(.+)$/i', (string)$authHeader, $matches)) {
                try {
                    $decoded = (array)\Firebase\JWT\JWT::decode(
                        trim($matches[1]),
                        new \Firebase\JWT\Key(\App\Api\V1\Security\JwtManager::getSecret(), 'HS256')
                    );
                    if (!empty($decoded['sub'])) {
                        $identifier = (string)$decoded['sub'];
                        $column = 'id';
                    } elseif (!empty($decoded['email'])) {
                        $identifier = (string)$decoded['email'];
                        $column = 'email';
                    }
                } catch (\Throwable $e) {}
            }
        }

        // 3. Check Cookie token
        if ($identifier === null && !empty($_COOKIE['ak23_token'])) {
            try {
                $decoded = (array)\Firebase\JWT\JWT::decode(
                    trim($_COOKIE['ak23_token']),
                    new \Firebase\JWT\Key(\App\Api\V1\Security\JwtManager::getSecret(), 'HS256')
                );
                if (!empty($decoded['sub'])) {
                    $identifier = (string)$decoded['sub'];
                    $column = 'id';
                } elseif (!empty($decoded['email'])) {
                    $identifier = (string)$decoded['email'];
                    $column = 'email';
                }
            } catch (\Throwable $e) {}
        }

        // 4. Check active PHP session
        if ($identifier === null) {
            if (session_status() !== PHP_SESSION_ACTIVE) {
                @session_start();
            }
            $sessionId = $_SESSION['ak23_user_id'] ?? $_SESSION['user_id'] ?? $_SESSION['admin_user_id'] ?? null;
            if (!empty($sessionId)) {
                $identifier = (string)$sessionId;
                $column = 'id';
            } elseif (!empty($_SESSION['user_email'])) {
                $identifier = (string)$_SESSION['user_email'];
                $column = 'email';
            }
        }

        // 5. Check delegated headers (for legacy server-to-server calls)
        if ($identifier === null) {
            $delegatedEmail = $request->getHeader('X-Authenticated-User-Email') ?? $request->getHeader('x-authenticated-user-email');
            $delegatedId = $request->getHeader('X-Authenticated-User-Id') ?? $request->getHeader('x-authenticated-user-id');
            if (!empty($delegatedEmail)) {
                $identifier = trim((string)$delegatedEmail);
                $column = 'email';
            } elseif (!empty($delegatedId)) {
                $identifier = trim((string)$delegatedId);
                $column = 'id';
            }
        }

        if ($identifier === null) {
            $errorResponse = Response::error(
                'unauthorized',
                'User authentication required. Please log in.',
                401
            );
            return null;
        }

        $stmt = $this->db->prepare("
            SELECT id, email, role, full_name, is_active, preferred_currency, preferred_language 
            FROM users 
            WHERE {$column} = :ident 
            LIMIT 1
        ");
        $stmt->execute([':ident' => $identifier]);
        $user = $stmt->fetch();

        if (!$user) {
            $errorResponse = Response::error('user_not_found', "User account not found.", 404);
            return null;
        }

        return $user;
    }
}

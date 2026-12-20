<?php

declare(strict_types=1);

namespace Pediacare\Controllers;

use Pediacare\Support\Navigation;
use InvalidArgumentException;
use Pediacare\Core\Request;
use Pediacare\Core\Response;
use Pediacare\Core\View;
use Pediacare\Services\AuthService;
use Pediacare\Services\PurokService;
use Pediacare\Services\ReferralReportService;
use Pediacare\Support\ReportOutput;

final class ReferralController
{
    public function __construct(
        private readonly ReferralReportService $referrals,
        private readonly PurokService $puroks,
        private readonly AuthService $auth,
        private readonly View $view
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $this->auth->currentUser();
        $results = null;
        $error = null;
        try {
            $format = ReportOutput::format($request->query);
            $results = $this->referrals->list($request->query, $user['role'] ?? '', $format !== 'html');
            if ($format === 'csv') {
                return ReportOutput::csv('referrals', $results);
            }
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        }
        $values = [];
        foreach (['from' => date('Y-m-01'), 'to' => date('Y-m-d'), 'purok_id' => '', 'referred_to' => '', 'include_archived' => '0'] as $key => $default) {
            $values[$key] = is_string($request->query[$key] ?? null) ? $request->query[$key] : $default;
        }
        $pageUrl = static fn (int $page): string => '/reports/referrals?' . http_build_query(
            array_replace($results['filters'] ?? [], ['page' => $page]), '', '&', PHP_QUERY_RFC3986);

        return new Response($this->view->render('reports/referrals', [
            'title' => 'Referral list', 'userName' => $user['name'] ?? null, 'navigation' => Navigation::for($this->auth->currentUser()['role'] ?? '', '/reports/referrals'),
            'results' => $results, 'values' => $values, 'error' => $error, 'puroks' => $this->puroks->all(),
            'isReport' => true, 'isPrint' => $error === null && ($format ?? 'html') === 'print',
            'outputLinks' => $results === null ? [] : ReportOutput::links('/reports/referrals', $results['filters']),
            'previousUrl' => $results !== null && $results['page'] > 1 ? $pageUrl($results['page'] - 1) : null,
            'nextUrl' => $results !== null && $results['page'] < $results['pages'] ? $pageUrl($results['page'] + 1) : null,
        ]), $error === null ? 200 : 422, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}

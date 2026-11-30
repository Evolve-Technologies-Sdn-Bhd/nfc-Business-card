<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Analytics;
use App\Models\LandingPage;
use App\Models\NfcTag;
use App\Models\SocialLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class AnalyticsController extends Controller
{
    /**
     * GET /api/analytics/summary — the profile analytics dashboard.
     *
     * Query: period=7d|30d|90d|12m|custom (from/to Y-m-d for custom),
     *        granularity=day|week|month (default chosen from the range),
     *        tz=IANA timezone of the viewer, card_id, employee_id (Business).
     *
     * Scope: the caller's own cards; Business owners and business admins also
     * see the team's cards. Any card_id / employee_id outside that scope is 403.
     */
    public function summary(Request $request, \App\Services\AnalyticsSummaryService $summaryService)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'period' => 'nullable|in:7d,30d,90d,12m,custom',
            'from' => 'required_if:period,custom|nullable|date_format:Y-m-d',
            'to' => 'required_if:period,custom|nullable|date_format:Y-m-d|after_or_equal:from',
            'granularity' => 'nullable|in:day,week,month',
            'tz' => 'nullable|timezone',
            'card_id' => 'nullable|integer',
            'employee_id' => 'nullable|integer',
        ]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $user = $request->user();
        $tz = $request->input('tz') ?: config('app.timezone', 'UTC');

        $business = $user->canManageBusiness() ? $user->resolvedBusinessAccount() : null;
        $scope = \App\Models\NfcCard::query()
            ->where(function ($q) use ($user, $business) {
                $q->where('user_id', $user->id);
                if ($business) {
                    $q->orWhere('business_account_id', $business->id)
                        ->orWhere('user_id', $business->id)
                        ->orWhereIn('user_id', $business->employees()->select('id'));
                }
            });

        if ($request->filled('employee_id')) {
            if (!$business) {
                return response()->json(['success' => false, 'message' => 'Not allowed'], 403);
            }
            $scope->where('user_id', $request->integer('employee_id'));
        }

        $cards = $scope->orderBy('created_at')->get(['id', 'user_id', 'nfc_card_id', 'card_owner', 'is_digital', 'status', 'created_at']);

        if ($request->filled('card_id')) {
            $cards = $cards->where('id', $request->integer('card_id'))->values();
            if ($cards->isEmpty()) {
                return response()->json(['success' => false, 'message' => 'Card not found'], 403);
            }
        }

        $period = $request->input('period', '30d');
        $now = Carbon::now($tz);
        [$from, $to] = match ($period) {
            '7d' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
            '90d' => [$now->copy()->subDays(89)->startOfDay(), $now->copy()->endOfDay()],
            '12m' => [$now->copy()->subMonths(11)->startOfMonth(), $now->copy()->endOfDay()],
            'custom' => [
                Carbon::createFromFormat('Y-m-d', $request->input('from'), $tz)->startOfDay(),
                Carbon::createFromFormat('Y-m-d', $request->input('to'), $tz)->endOfDay(),
            ],
            default => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
        };
        if ($from->diffInDays($to) > 731) {
            return response()->json(['success' => false, 'message' => 'Please choose a range of two years or less.'], 422);
        }

        $days = $from->diffInDays($to) + 1;
        $granularity = $request->input('granularity') ?: ($days > 120 ? 'month' : ($days > 45 ? 'week' : 'day'));

        return response()->json([
            'success' => true,
            'data' => $summaryService->summarize($cards, $from, $to, $tz, $granularity),
            'scope' => [
                'is_team' => (bool) $business,
                'card_count' => $cards->count(),
            ],
        ]);
    }

    public function track(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'trackable_type' => 'required|string|in:App\Models\LandingPage,App\Models\NfcTag,App\Models\SocialLink',
            'trackable_id' => 'required|integer',
            'action' => 'required|string',
            'data' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $analytics = Analytics::create([
            'trackable_type' => $request->trackable_type,
            'trackable_id' => $request->trackable_id,
            'action' => $request->action,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'device_type' => $this->getDeviceType($request->userAgent()),
            'browser' => $this->getBrowser($request->userAgent()),
            'platform' => $this->getPlatform($request->userAgent()),
            'data' => $request->data,
        ]);

        // If it's a link click, increment the click count
        if ($request->action === 'link_click' && $request->trackable_type === 'App\Models\SocialLink') {
            $link = SocialLink::find($request->trackable_id);
            if ($link) {
                $link->incrementClickCount();
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Analytics tracked successfully'
        ]);
    }

    public function overview(Request $request)
    {
        $user = $request->user();
        
        // Get user's first NFC card and landing page
        $nfcCard = $user->nfcCards()->first();
        if (!$nfcCard || !$nfcCard->landingPage) {
            return response()->json([
                'success' => false,
                'message' => 'No landing page found'
            ], 404);
        }
        
        $landingPage = $nfcCard->landingPage;
        $nfcTag = $user->nfcTag;

        // Get date range (default to last 30 days)
        $endDate = Carbon::now();
        $startDate = $endDate->copy()->subDays(30);

        // Landing page views
        $landingPageViews = Analytics::where('trackable_type', LandingPage::class)
            ->where('trackable_id', $landingPage->id)
            ->where('action', 'landing_page_view')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();

        // NFC taps
        $nfcTaps = 0;
        if ($nfcTag) {
            $nfcTaps = Analytics::where('trackable_type', NfcTag::class)
                ->where('trackable_id', $nfcTag->id)
                ->where('action', 'nfc_tap')
                ->whereBetween('created_at', [$startDate, $endDate])
                ->count();
        }

        // Link clicks
        $linkClicks = Analytics::where('trackable_type', SocialLink::class)
            ->whereIn('trackable_id', $landingPage->socialLinks->pluck('id'))
            ->where('action', 'link_click')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();

        // Daily breakdown for the last 7 days
        $dailyStats = Analytics::where(function ($query) use ($landingPage, $nfcTag) {
            $query->where(function ($q) use ($landingPage) {
                $q->where('trackable_type', LandingPage::class)
                    ->where('trackable_id', $landingPage->id)
                    ->where('action', 'landing_page_view');
            });

            if ($nfcTag) {
                $query->orWhere(function ($q) use ($nfcTag) {
                    $q->where('trackable_type', NfcTag::class)
                        ->where('trackable_id', $nfcTag->id)
                        ->where('action', 'nfc_tap');
                });
            }
        })
            ->whereBetween('created_at', [Carbon::now()->subDays(7), Carbon::now()])
            ->selectRaw('DATE(created_at) as date, COUNT(*) as count')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // Top performing links
        $topLinks = $landingPage->socialLinks()
            ->withCount(['analytics as click_count' => function ($query) use ($startDate, $endDate) {
                $query->where('action', 'link_click')
                    ->whereBetween('created_at', [$startDate, $endDate]);
            }])
            ->orderByDesc('click_count')
            ->limit(5)
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'overview' => [
                    'landing_page_views' => $landingPageViews,
                    'nfc_taps' => $nfcTaps,
                    'link_clicks' => $linkClicks,
                    'total_interactions' => $landingPageViews + $nfcTaps + $linkClicks,
                ],
                'daily_stats' => $dailyStats,
                'top_links' => $topLinks,
                'date_range' => [
                    'start' => $startDate->format('Y-m-d'),
                    'end' => $endDate->format('Y-m-d'),
                ]
            ]
        ]);
    }

    public function profileAnalytics(Request $request)
    {
        $user = $request->user();
        
        // Get user's first NFC card and landing page
        $nfcCard = $user->nfcCards()->first();
        if (!$nfcCard || !$nfcCard->landingPage) {
            return response()->json([
                'success' => false,
                'message' => 'No landing page found'
            ], 404);
        }
        
        $landingPage = $nfcCard->landingPage;

        // Get date range from request or default to last 30 days
        $endDate = Carbon::now();
        $startDate = $request->get('start_date')
            ? Carbon::parse($request->get('start_date'))
            : $endDate->copy()->subDays(30);

        // Landing page views over time
        $landingPageViews = Analytics::where('trackable_type', LandingPage::class)
            ->where('trackable_id', $landingPage->id)
            ->where('action', 'landing_page_view')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('DATE(created_at) as date, COUNT(*) as count')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // Device breakdown
        $deviceBreakdown = Analytics::where('trackable_type', LandingPage::class)
            ->where('trackable_id', $landingPage->id)
            ->where('action', 'landing_page_view')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('device_type, COUNT(*) as count')
            ->groupBy('device_type')
            ->get();

        // Browser breakdown
        $browserBreakdown = Analytics::where('trackable_type', LandingPage::class)
            ->where('trackable_id', $landingPage->id)
            ->where('action', 'landing_page_view')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('browser, COUNT(*) as count')
            ->groupBy('browser')
            ->get();

        // Platform breakdown
        $platformBreakdown = Analytics::where('trackable_type', LandingPage::class)
            ->where('trackable_id', $landingPage->id)
            ->where('action', 'landing_page_view')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('platform, COUNT(*) as count')
            ->groupBy('platform')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'landing_page_views' => $landingPageViews,
                'device_breakdown' => $deviceBreakdown,
                'browser_breakdown' => $browserBreakdown,
                'platform_breakdown' => $platformBreakdown,
                'total_views' => $landingPageViews->sum('count'),
                'date_range' => [
                    'start' => $startDate->format('Y-m-d'),
                    'end' => $endDate->format('Y-m-d'),
                ]
            ]
        ]);
    }

    public function nfcAnalytics(Request $request, NfcTag $tag)
    {
        // Check ownership
        if ($tag->user_id !== $request->user()->id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        // Check if user has premium subscription for detailed analytics
        $hasPremiumSubscription = $request->user()->hasPremiumSubscription();

        // Get date range from request or default to last 30 days
        $endDate = Carbon::now();
        $startDate = $request->get('start_date')
            ? Carbon::parse($request->get('start_date'))
            : $endDate->copy()->subDays(30);

        // NFC taps over time
        $nfcTaps = Analytics::where('trackable_type', NfcTag::class)
            ->where('trackable_id', $tag->id)
            ->where('action', 'nfc_tap')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('DATE(created_at) as date, COUNT(*) as count')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // Device breakdown for NFC taps
        $deviceBreakdown = Analytics::where('trackable_type', NfcTag::class)
            ->where('trackable_id', $tag->id)
            ->where('action', 'nfc_tap')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('device_type, COUNT(*) as count')
            ->groupBy('device_type')
            ->get();

        // Platform breakdown for NFC taps
        $platformBreakdown = Analytics::where('trackable_type', NfcTag::class)
            ->where('trackable_id', $tag->id)
            ->where('action', 'nfc_tap')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('platform, COUNT(*) as count')
            ->groupBy('platform')
            ->get();

        // Recent taps
        $recentTaps = Analytics::where('trackable_type', NfcTag::class)
            ->where('trackable_id', $tag->id)
            ->where('action', 'nfc_tap')
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        $responseData = [
            'nfc_taps' => $nfcTaps,
            'total_taps' => $nfcTaps->sum('count'),
            'tag_info' => $tag,
            'date_range' => [
                'start' => $startDate->format('Y-m-d'),
                'end' => $endDate->format('Y-m-d'),
            ]
        ];

        // Add detailed analytics only for premium users
        if ($hasPremiumSubscription) {
            $responseData['device_breakdown'] = $deviceBreakdown;
            $responseData['platform_breakdown'] = $platformBreakdown;
            $responseData['recent_taps'] = $recentTaps;
        }

        return response()->json([
            'success' => true,
            'data' => $responseData
        ]);
    }

    private function getDeviceType($userAgent)
    {
        if (preg_match('/Mobile|Android|iPhone|iPad/', $userAgent)) {
            return 'mobile';
        } elseif (preg_match('/Tablet|iPad/', $userAgent)) {
            return 'tablet';
        } else {
            return 'desktop';
        }
    }

    private function getBrowser($userAgent)
    {
        if (preg_match('/Chrome/', $userAgent)) {
            return 'Chrome';
        } elseif (preg_match('/Firefox/', $userAgent)) {
            return 'Firefox';
        } elseif (preg_match('/Safari/', $userAgent)) {
            return 'Safari';
        } elseif (preg_match('/Edge/', $userAgent)) {
            return 'Edge';
        } else {
            return 'Other';
        }
    }

    private function getPlatform($userAgent)
    {
        if (preg_match('/Windows/', $userAgent)) {
            return 'Windows';
        } elseif (preg_match('/Mac/', $userAgent)) {
            return 'macOS';
        } elseif (preg_match('/Linux/', $userAgent)) {
            return 'Linux';
        } elseif (preg_match('/Android/', $userAgent)) {
            return 'Android';
        } elseif (preg_match('/iPhone|iPad/', $userAgent)) {
            return 'iOS';
        } else {
            return 'Other';
        }
    }

    /**
     * Get business overview analytics (all cards for business account)
     */
    public function businessOverview(Request $request)
    {
        $user = $request->user();
        
        // Check if user is business plan
        if ($user->subscription_plan !== 'business') {
            return response()->json([
                'success' => false,
                'message' => 'This endpoint is only for Business Plan users'
            ], 403);
        }

        // Get period from request
        $period = $request->get('period', '30d');
        $dates = $this->getPeriodDates($period);
        $startDate = $dates['start'];
        $endDate = $dates['end'];
        $previousStartDate = $dates['previous_start'];
        $previousEndDate = $dates['previous_end'];

        // Get all NFC cards for this business account
        $nfcCardIds = \App\Models\NfcCard::where(function($query) use ($user) {
            $query->where('user_id', $user->id)
                  ->orWhere('business_account_id', $user->id);
        })->pluck('id')->toArray();

        // Employee filter
        $employeeId = $request->get('employee_id');
        if ($employeeId) {
            $nfcCardIds = \App\Models\NfcCard::where('user_id', $employeeId)
                ->whereIn('id', $nfcCardIds)
                ->pluck('id')->toArray();
        }

        if (empty($nfcCardIds)) {
            return response()->json([
                'success' => true,
                'data' => $this->getEmptyAnalyticsData()
            ]);
        }

        // Calculate analytics
        $analytics = $this->calculateAnalyticsForCards($nfcCardIds, $startDate, $endDate, $previousStartDate, $previousEndDate);
        
        // Get recent taps
        $recentTaps = Analytics::where('trackable_type', \App\Models\NfcCard::class)
            ->whereIn('trackable_id', $nfcCardIds)
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get();

        $analytics['recent_taps'] = $recentTaps;

        // Add daily taps for chart
        $dailyTaps = Analytics::where('trackable_type', \App\Models\NfcCard::class)
            ->whereIn('trackable_id', $nfcCardIds)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('DATE(created_at) as date, COUNT(*) as count')
            ->groupBy('date')
            ->orderBy('date')
            ->get();
        $analytics['daily_taps'] = $dailyTaps;

        return response()->json([
            'success' => true,
            'data' => $analytics
        ]);
    }

    /**
     * Get analytics for a single NFC card
     */
    public function nfcCardAnalytics(Request $request, $cardId)
    {
        $user = $request->user();
        
        // Find the NFC card
        $nfcCard = \App\Models\NfcCard::find($cardId);
        
        if (!$nfcCard) {
            return response()->json([
                'success' => false,
                'message' => 'NFC card not found'
            ], 404);
        }

        // Check ownership
        if ($nfcCard->user_id !== $user->id && $nfcCard->business_account_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        // Get period from request
        $period = $request->get('period', '30d');
        $dates = $this->getPeriodDates($period);
        $startDate = $dates['start'];
        $endDate = $dates['end'];
        $previousStartDate = $dates['previous_start'];
        $previousEndDate = $dates['previous_end'];

        // Calculate analytics for this single card
        $analytics = $this->calculateAnalyticsForCards([$cardId], $startDate, $endDate, $previousStartDate, $previousEndDate);
        
        // Get recent taps for this card
        $recentTaps = Analytics::where('trackable_type', \App\Models\NfcCard::class)
            ->where('trackable_id', $cardId)
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get();

        $analytics['recent_taps'] = $recentTaps;
        $analytics['card_info'] = $nfcCard;

        // Add daily taps for chart
        $dailyTaps = Analytics::where('trackable_type', \App\Models\NfcCard::class)
            ->where('trackable_id', $cardId)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('DATE(created_at) as date, COUNT(*) as count')
            ->groupBy('date')
            ->orderBy('date')
            ->get();
        $analytics['daily_taps'] = $dailyTaps;

        return response()->json([
            'success' => true,
            'data' => $analytics
        ]);
    }

    /**
     * Export business overview analytics
     */
    public function businessOverviewExport(Request $request)
    {
        $user = $request->user();
        
        if ($user->subscription_plan !== 'business') {
            return response()->json([
                'success' => false,
                'message' => 'This endpoint is only for Business Plan users'
            ], 403);
        }

        $period = $request->get('period', '30d');
        $dates = $this->getPeriodDates($period);

        // Get all NFC cards for this business account
        $nfcCards = \App\Models\NfcCard::where(function($query) use ($user) {
            $query->where('user_id', $user->id)
                  ->orWhere('business_account_id', $user->id);
        })->get();

        // Build CSV data
        $csvData = $this->buildExportCsv($nfcCards, $dates['start'], $dates['end']);

        return response($csvData, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="business_analytics_' . date('Y-m-d') . '.csv"',
        ]);
    }

    /**
     * Export single NFC card analytics
     */
    public function nfcCardExport(Request $request, $cardId)
    {
        $user = $request->user();
        
        $nfcCard = \App\Models\NfcCard::find($cardId);
        
        if (!$nfcCard) {
            return response()->json([
                'success' => false,
                'message' => 'NFC card not found'
            ], 404);
        }

        if ($nfcCard->user_id !== $user->id && $nfcCard->business_account_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        $period = $request->get('period', '30d');
        $dates = $this->getPeriodDates($period);

        $csvData = $this->buildExportCsv(collect([$nfcCard]), $dates['start'], $dates['end']);

        return response($csvData, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="card_analytics_' . $nfcCard->nfc_card_id . '_' . date('Y-m-d') . '.csv"',
        ]);
    }

    /**
     * Helper: Get date range based on period
     */
    private function getPeriodDates($period)
    {
        $endDate = Carbon::now();
        
        switch ($period) {
            case '7d':
                $days = 7;
                break;
            case '90d':
                $days = 90;
                break;
            case '1y':
                $days = 365;
                break;
            default:
                $days = 30;
        }

        $startDate = $endDate->copy()->subDays($days);
        $previousEndDate = $startDate->copy()->subDay();
        $previousStartDate = $previousEndDate->copy()->subDays($days);

        return [
            'start' => $startDate,
            'end' => $endDate,
            'previous_start' => $previousStartDate,
            'previous_end' => $previousEndDate,
        ];
    }

    /**
     * Helper: Calculate analytics for given card IDs
     */
    private function calculateAnalyticsForCards($cardIds, $startDate, $endDate, $previousStartDate, $previousEndDate)
    {
        // Current period stats
        $currentTaps = Analytics::where('trackable_type', \App\Models\NfcCard::class)
            ->whereIn('trackable_id', $cardIds)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();

        $currentUniqueVisitors = Analytics::where('trackable_type', \App\Models\NfcCard::class)
            ->whereIn('trackable_id', $cardIds)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->distinct('ip_address')
            ->count('ip_address');

        // Previous period stats for growth calculation
        $previousTaps = Analytics::where('trackable_type', \App\Models\NfcCard::class)
            ->whereIn('trackable_id', $cardIds)
            ->whereBetween('created_at', [$previousStartDate, $previousEndDate])
            ->count();

        $previousUniqueVisitors = Analytics::where('trackable_type', \App\Models\NfcCard::class)
            ->whereIn('trackable_id', $cardIds)
            ->whereBetween('created_at', [$previousStartDate, $previousEndDate])
            ->distinct('ip_address')
            ->count('ip_address');

        // Calculate growth percentages
        $tapGrowth = $previousTaps > 0 ? round((($currentTaps - $previousTaps) / $previousTaps) * 100, 1) : 0;
        $visitorGrowth = $previousUniqueVisitors > 0 ? round((($currentUniqueVisitors - $previousUniqueVisitors) / $previousUniqueVisitors) * 100, 1) : 0;

        // Device breakdown
        $deviceBreakdown = Analytics::where('trackable_type', \App\Models\NfcCard::class)
            ->whereIn('trackable_id', $cardIds)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('device_type as type, COUNT(*) as count')
            ->groupBy('device_type')
            ->get()
            ->map(function ($item) use ($currentTaps) {
                return [
                    'type' => ucfirst($item->type ?? 'Unknown'),
                    'count' => $item->count,
                    'percentage' => $currentTaps > 0 ? round(($item->count / $currentTaps) * 100, 1) : 0,
                ];
            });

        // Top locations (by country/city)
        $topLocations = Analytics::where('trackable_type', \App\Models\NfcCard::class)
            ->whereIn('trackable_id', $cardIds)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->whereNotNull('city')
            ->selectRaw('COALESCE(city, country, "Unknown") as name, COUNT(*) as taps')
            ->groupBy('name')
            ->orderByDesc('taps')
            ->limit(5)
            ->get();

        // If no location data, use IP-based grouping
        if ($topLocations->isEmpty()) {
            $topLocations = Analytics::where('trackable_type', \App\Models\NfcCard::class)
                ->whereIn('trackable_id', $cardIds)
                ->whereBetween('created_at', [$startDate, $endDate])
                ->selectRaw('SUBSTRING(ip_address, 1, 11) as name, COUNT(*) as taps')
                ->groupBy('name')
                ->orderByDesc('taps')
                ->limit(5)
                ->get()
                ->map(function ($item) {
                    return [
                        'name' => 'IP: ' . $item->name . '...',
                        'taps' => $item->taps,
                    ];
                });
        }

        $topLocation = $topLocations->first();

        // Peak hours
        $peakHours = Analytics::where('trackable_type', \App\Models\NfcCard::class)
            ->whereIn('trackable_id', $cardIds)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw($this->hourExpression() . ' as hour, COUNT(*) as taps')
            ->groupBy('hour')
            ->orderByDesc('taps')
            ->limit(5)
            ->get()
            ->map(function ($item) use ($currentTaps) {
                $hour = $item->hour;
                $timeLabel = $hour < 12 ? "{$hour}:00 AM" : ($hour == 12 ? "12:00 PM" : ($hour - 12) . ":00 PM");
                if ($hour == 0) $timeLabel = "12:00 AM";
                
                return [
                    'time' => $timeLabel,
                    'taps' => $item->taps,
                    'percentage' => $currentTaps > 0 ? round(($item->taps / $currentTaps) * 100, 1) : 0,
                ];
            });

        // Calculate average engagement (using data field if available, otherwise estimate)
        $avgEngagement = Analytics::where('trackable_type', \App\Models\NfcCard::class)
            ->whereIn('trackable_id', $cardIds)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->avg(DB::raw('COALESCE(JSON_EXTRACT(data, "$.duration"), 0)')) ?? 0;
        
        // Engagement time is only what visitors' events actually reported;
        // it used to be filled with a random number when there was none.

        // Calculate performance score
        $performanceScore = $this->calculatePerformanceScore($currentTaps, $currentUniqueVisitors, $tapGrowth, $avgEngagement);

        return [
            'total_taps' => $currentTaps,
            'tap_growth' => $tapGrowth,
            'unique_visitors' => $currentUniqueVisitors,
            'visitor_growth' => $visitorGrowth,
            'avg_engagement' => round($avgEngagement, 1),
            'engagement_growth' => null, // not measured (was a random number)
            'top_location' => $topLocation ? $topLocation['name'] ?? $topLocation->name ?? 'Unknown' : 'Unknown',
            'top_location_taps' => $topLocation ? $topLocation['taps'] ?? $topLocation->taps ?? 0 : 0,
            'performance_score' => $performanceScore,
            'device_breakdown' => $deviceBreakdown,
            'top_locations' => $topLocations,
            'peak_hours' => $peakHours,
            'date_range' => [
                'start' => $startDate->format('Y-m-d'),
                'end' => $endDate->format('Y-m-d'),
            ],
        ];
    }

    /**
     * Helper: Calculate performance score
     */
    private function calculatePerformanceScore($taps, $uniqueVisitors, $growth, $engagement)
    {
        $score = 0;
        
        // Taps contribution (max 30 points)
        $score += min(30, $taps * 0.5);
        
        // Unique visitors contribution (max 25 points)
        $score += min(25, $uniqueVisitors * 0.3);
        
        // Growth contribution (max 25 points)
        $score += min(25, max(0, $growth + 10));
        
        // Engagement contribution (max 20 points)
        $score += min(20, $engagement * 0.4);
        
        return min(100, round($score));
    }

    /**
     * Helper: Get empty analytics data structure
     */
    private function getEmptyAnalyticsData()
    {
        return [
            'total_taps' => 0,
            'tap_growth' => 0,
            'unique_visitors' => 0,
            'visitor_growth' => 0,
            'avg_engagement' => 0,
            'engagement_growth' => 0,
            'top_location' => 'No data',
            'top_location_taps' => 0,
            'performance_score' => 0,
            'device_breakdown' => [],
            'top_locations' => [],
            'peak_hours' => [],
            'recent_taps' => [],
        ];
    }

    /**
     * Helper: Build CSV export data
     */
    private function buildExportCsv($nfcCards, $startDate, $endDate)
    {
        $headers = ['Card ID', 'Card Owner', 'Total Taps', 'Unique Visitors', 'Top Device', 'Top Location', 'Avg Engagement'];
        $rows = [$headers];

        foreach ($nfcCards as $card) {
            $cardAnalytics = Analytics::where('trackable_type', \App\Models\NfcCard::class)
                ->where('trackable_id', $card->id)
                ->whereBetween('created_at', [$startDate, $endDate]);

            $totalTaps = $cardAnalytics->count();
            $uniqueVisitors = (clone $cardAnalytics)->distinct('ip_address')->count('ip_address');
            
            $topDevice = (clone $cardAnalytics)
                ->selectRaw('device_type, COUNT(*) as count')
                ->groupBy('device_type')
                ->orderByDesc('count')
                ->first();

            $topLocation = (clone $cardAnalytics)
                ->whereNotNull('city')
                ->selectRaw('city, COUNT(*) as count')
                ->groupBy('city')
                ->orderByDesc('count')
                ->first();

            $rows[] = [
                $card->nfc_card_id ?? $card->id,
                $card->card_owner ?? 'N/A',
                $totalTaps,
                $uniqueVisitors,
                $topDevice ? ucfirst($topDevice->device_type) : 'N/A',
                $topLocation ? $topLocation->city : 'N/A',
                'Not measured',
            ];
        }

        // Convert to CSV string
        $csv = '';
        foreach ($rows as $row) {
            $csv .= implode(',', array_map(function($field) {
                return '"' . str_replace('"', '""', $field) . '"';
            }, $row)) . "\n";
        }

        return $csv;
    }

    /**
     * Get user overview analytics (all cards for Premium/Basic users)
     */
    public function userOverview(Request $request)
    {
        $user = $request->user();

        // Get period from request
        $period = $request->get('period', '30d');
        $dates = $this->getPeriodDates($period);
        $startDate = $dates['start'];
        $endDate = $dates['end'];
        $previousStartDate = $dates['previous_start'];
        $previousEndDate = $dates['previous_end'];

        // Get all NFC cards for this user
        $nfcCardIds = \App\Models\NfcCard::where('user_id', $user->id)
            ->pluck('id')->toArray();

        if (empty($nfcCardIds)) {
            return response()->json([
                'success' => true,
                'data' => $this->getEmptyAnalyticsData()
            ]);
        }

        // Calculate analytics
        $analytics = $this->calculateAnalyticsForCards($nfcCardIds, $startDate, $endDate, $previousStartDate, $previousEndDate);
        
        // Get recent taps
        $recentTaps = Analytics::where('trackable_type', \App\Models\NfcCard::class)
            ->whereIn('trackable_id', $nfcCardIds)
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get();

        $analytics['recent_taps'] = $recentTaps;

        // Add daily taps for chart
        $dailyTaps = Analytics::where('trackable_type', \App\Models\NfcCard::class)
            ->whereIn('trackable_id', $nfcCardIds)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('DATE(created_at) as date, COUNT(*) as count')
            ->groupBy('date')
            ->orderBy('date')
            ->get();
        $analytics['daily_taps'] = $dailyTaps;

        return response()->json([
            'success' => true,
            'data' => $analytics
        ]);
    }

    /**
     * Export user overview analytics
     */
    public function userOverviewExport(Request $request)
    {
        $user = $request->user();

        $period = $request->get('period', '30d');
        $dates = $this->getPeriodDates($period);

        // Get all NFC cards for this user
        $nfcCards = \App\Models\NfcCard::where('user_id', $user->id)->get();

        // Build CSV data
        $csvData = $this->buildExportCsv($nfcCards, $dates['start'], $dates['end']);

        return response($csvData, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="user_analytics_' . date('Y-m-d') . '.csv"',
        ]);
    }

    /**
     * SQL for "hour of day" that works on every supported driver
     * (MySQL in production, SQLite in local development).
     */
    private function hourExpression(): string
    {
        return \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%H', created_at) AS INTEGER)"
            : 'HOUR(created_at)';
    }
}

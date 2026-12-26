<?php

namespace App\Services\Analytics;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class PlaylistAnalyticsService
{
    private const CACHE_TTL = 300;


    public function getPlatformSummary(): array
    {
        return Cache::remember('analytics:playlist_summary:' . now()->toDateString(), self::CACHE_TTL, function (): array {
            $playlists = DB::table('playlists')
                ->selectRaw('
                    COUNT(*) as total,
                    SUM(CASE WHEN type = ? THEN 1 ELSE 0 END) as system_count,
                    SUM(CASE WHEN type != ? AND is_public = 1 THEN 1 ELSE 0 END) as user_public_count,
                    COALESCE(SUM(total_views), 0) as total_views
                ', ['system', 'system'])
                ->first();

            $plays = (int) DB::table('user_playlist_histories')
                ->selectRaw('COALESCE(SUM(play_count), 0) as total')
                ->value('total');

            $activeToday = (int) DB::table('user_playlist_histories')
                ->where('last_listened_at', '>=', now()->startOfDay())
                ->distinct('playlist_id')
                ->count('playlist_id');

            return [
                'total_playlists' => (int) ($playlists->total ?? 0),
                'system_playlists' => (int) ($playlists->system_count ?? 0),
                'user_public_playlists' => (int) ($playlists->user_public_count ?? 0),
                'total_views' => (int) ($playlists->total_views ?? 0),
                'total_plays' => $plays,
                'active_today' => $activeToday,
            ];
        });
    }


    public function getTopByEngagementToday(int $limit = 10): array
    {
        $today = now()->startOfDay();

        return Cache::remember(
            'analytics:playlist_top_today:' . now()->toDateString() . ':' . $limit,
            self::CACHE_TTL,
            fn (): array => $this->buildTodayRanking($today, $limit),
        );
    }


    public function getTopByViews(int $limit = 15): array
    {
        return Cache::remember(
            'analytics:playlist_top_views:' . $limit,
            self::CACHE_TTL,
            function () use ($limit): array {
                $rows = DB::table('playlists as p')
                    ->leftJoin('users as u', 'u.id', '=', 'p.user_id')
                    ->select([
                        'p.id',
                        'p.name',
                        'p.type',
                        'p.is_public',
                        'p.total_views',
                        'p.total_audios',
                        'u.name as owner_name',
                    ])
                    ->where('p.total_views', '>', 0)
                    ->orderByDesc('p.total_views')
                    ->limit($limit)
                    ->get();

                return $this->attachPlayTotals($rows);
            },
        );
    }


    public function getTopByPlays(int $limit = 15): array
    {
        return Cache::remember(
            'analytics:playlist_top_plays:' . $limit,
            self::CACHE_TTL,
            function () use ($limit): array {
                $rows = DB::table('playlists as p')
                    ->join('user_playlist_histories as uph', 'uph.playlist_id', '=', 'p.id')
                    ->leftJoin('users as u', 'u.id', '=', 'p.user_id')
                    ->groupBy('p.id', 'p.name', 'p.type', 'p.is_public', 'p.total_views', 'p.total_audios', 'u.name')
                    ->selectRaw('
                        p.id,
                        p.name,
                        p.type,
                        p.is_public,
                        p.total_views,
                        p.total_audios,
                        u.name as owner_name,
                        COALESCE(SUM(uph.play_count), 0) as total_plays
                    ')
                    ->having('total_plays', '>', 0)
                    ->orderByDesc('total_plays')
                    ->limit($limit)
                    ->get();

                $ranked = [];
                foreach ($rows as $i => $row) {
                    $item = (array) $row;
                    $item['total_plays'] = (int) $item['total_plays'];
                    $item['total_views'] = (int) $item['total_views'];
                    $item['rank'] = $i + 1;
                    $ranked[] = $item;
                }

                return $ranked;
            },
        );
    }


    private function buildTodayRanking(Carbon $today, int $limit): array
    {
        $stats = DB::table('user_playlist_histories as uph')
            ->join('playlists as p', 'p.id', '=', 'uph.playlist_id')
            ->leftJoin('users as u', 'u.id', '=', 'p.user_id')
            ->where('uph.last_listened_at', '>=', $today)
            ->groupBy('p.id', 'p.name', 'p.type', 'p.is_public', 'p.total_views', 'p.total_audios', 'u.name')
            ->selectRaw('
                p.id,
                p.name,
                p.type,
                p.is_public,
                p.total_views,
                p.total_audios,
                u.name as owner_name,
                COUNT(DISTINCT uph.user_id) as listeners_today,
                COALESCE(SUM(uph.play_count), 0) as total_plays
            ')
            ->orderByDesc('listeners_today')
            ->orderByDesc('total_plays')
            ->limit($limit)
            ->get();

        $ranked = [];
        foreach ($stats as $i => $row) {
            $item = (array) $row;
            $item['listeners_today'] = (int) $item['listeners_today'];
            $item['total_plays'] = (int) $item['total_plays'];
            $item['total_views'] = (int) $item['total_views'];
            $item['rank'] = $i + 1;
            $ranked[] = $item;
        }

        return $ranked;
    }


    private function attachPlayTotals($rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        $ids = $rows->pluck('id')->all();
        $playTotals = DB::table('user_playlist_histories')
            ->whereIn('playlist_id', $ids)
            ->groupBy('playlist_id')
            ->selectRaw('playlist_id, COALESCE(SUM(play_count), 0) as total_plays')
            ->pluck('total_plays', 'playlist_id');

        $ranked = [];
        foreach ($rows as $i => $row) {
            $item = (array) $row;
            $item['total_views'] = (int) ($item['total_views'] ?? 0);
            $item['total_plays'] = (int) ($playTotals[$item['id']] ?? 0);
            $item['rank'] = $i + 1;
            $ranked[] = $item;
        }

        return $ranked;
    }
}

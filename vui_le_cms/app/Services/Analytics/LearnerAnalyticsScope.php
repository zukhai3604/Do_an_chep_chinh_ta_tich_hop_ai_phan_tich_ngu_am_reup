<?php

namespace App\Services\Analytics;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;


final class LearnerAnalyticsScope
{

    private const STAFF_ROLES = ['admin', 'mod'];

    public static function applyToUsers(Builder $query, string $usersAlias = 'users'): Builder
    {
        return $query
            ->where("{$usersAlias}.status", 'active')
            ->whereNull("{$usersAlias}.deleted_at")
            ->whereNotExists(function (Builder $sub) use ($usersAlias) {
                $sub->select(DB::raw('1'))
                    ->from('model_has_roles as mhr')
                    ->join('roles as r', 'r.id', '=', 'mhr.role_id')
                    ->whereColumn('mhr.model_id', "{$usersAlias}.id")
                    ->where('mhr.model_type', User::class)
                    ->whereIn('r.name', self::STAFF_ROLES);
            });
    }

    public static function activeLearnerIdsSubquery(): Builder
    {
        return self::applyToUsers(DB::table('users')->select('users.id'));
    }

    public static function countActiveOnDate(string $date): int
    {
        $learnerIds = self::activeLearnerIdsSubquery();

        $listeners = DB::table('user_learning_histories')
            ->whereDate('last_interacted_at', $date)
            ->whereIn('user_id', $learnerIds)
            ->distinct()
            ->pluck('user_id');

        $attempters = DB::table('cloze_attempts')
            ->whereDate('created_at', $date)
            ->whereIn('user_id', $learnerIds)
            ->distinct()
            ->pluck('user_id');

        return $listeners->merge($attempters)->unique()->count();
    }


    public static function countActivePerDay(Carbon $start, Carbon $end): array
    {
        $learnerIds = self::activeLearnerIdsSubquery();

        $listenerRows = DB::table('user_learning_histories')
            ->whereBetween('last_interacted_at', [$start, $end])
            ->whereIn('user_id', $learnerIds)
            ->selectRaw('DATE(last_interacted_at) as activity_date, user_id')
            ->get();

        $attemptRows = DB::table('cloze_attempts')
            ->whereBetween('created_at', [$start, $end])
            ->whereIn('user_id', $learnerIds)
            ->selectRaw('DATE(created_at) as activity_date, user_id')
            ->get();

        $byDate = [];

        foreach ($listenerRows->merge($attemptRows) as $row) {
            $date = Carbon::parse($row->activity_date)->toDateString();
            $byDate[$date][$row->user_id] = true;
        }

        return array_map('count', $byDate);
    }

    public static function countRegisteredLearners(): int
    {
        return (int) self::activeLearnerIdsSubquery()->count();
    }

    public static function countNewLearnersSince(Carbon $since): int
    {
        return (int) self::applyToUsers(DB::table('users'))
            ->where('users.created_at', '>=', $since)
            ->count();
    }


    public static function distinctActiveLearnerIdsBetween(Carbon $start, Carbon $end)
    {
        $learnerIds = self::activeLearnerIdsSubquery();

        $fromHistory = DB::table('user_learning_histories')
            ->whereBetween('last_interacted_at', [$start, $end])
            ->whereIn('user_id', $learnerIds)
            ->distinct()
            ->pluck('user_id');

        $fromAttempts = DB::table('cloze_attempts')
            ->whereBetween('created_at', [$start, $end])
            ->whereIn('user_id', $learnerIds)
            ->distinct()
            ->pluck('user_id');

        return $fromHistory->merge($fromAttempts)->unique()->values();
    }
}

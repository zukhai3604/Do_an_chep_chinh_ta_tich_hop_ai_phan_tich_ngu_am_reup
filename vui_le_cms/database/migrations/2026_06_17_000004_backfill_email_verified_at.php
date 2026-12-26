<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Người dùng cũ: đăng ký OTP / Google trước khi code ghi email_verified_at.
     */
    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::statement('
                UPDATE users u
                INNER JOIN user_auth_providers p ON p.user_id = u.id AND p.provider_name = ?
                SET u.email_verified_at = COALESCE(u.email_verified_at, u.created_at)
                WHERE u.email_verified_at IS NULL
            ', ['google']);

            DB::statement("
                UPDATE users
                SET email_verified_at = created_at
                WHERE email_verified_at IS NULL
                  AND status IN ('active', 'locked')
                  AND deleted_at IS NULL
            ");
        } else {
            $googleUserIds = DB::table('user_auth_providers')
                ->where('provider_name', 'google')
                ->pluck('user_id');

            DB::table('users')
                ->whereIn('id', $googleUserIds)
                ->whereNull('email_verified_at')
                ->update(['email_verified_at' => DB::raw('created_at')]);

            DB::table('users')
                ->whereNull('email_verified_at')
                ->whereIn('status', ['active', 'locked'])
                ->whereNull('deleted_at')
                ->update(['email_verified_at' => DB::raw('created_at')]);
        }
    }

    public function down(): void
    {
        // Không thu hồi — dữ liệu backfill không phân biệt được với xác minh thật.
    }
};

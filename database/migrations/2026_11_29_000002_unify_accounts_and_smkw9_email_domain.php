<?php

use App\Models\Member;
use App\Services\MemberAccountSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Migrasi domain email otomatis lama (@member.latekaje) -> @smkw9jepara.sch.id secara aman (anti-duplikat)
        $legacyUsers = DB::table('users')
            ->where('email', 'like', '%@member.latekaje')
            ->get(['id', 'email']);

        foreach ($legacyUsers as $row) {
            $newEmail = str_ireplace('@member.latekaje', '@'.MemberAccountSync::DEFAULT_EMAIL_DOMAIN, (string) $row->email);

            $exists = DB::table('users')
                ->where('email', $newEmail)
                ->where('id', '!=', $row->id)
                ->exists();

            if (! $exists) {
                DB::table('users')->where('id', $row->id)->update(['email' => $newEmail]);
            }
        }

        // 2. Pastikan seluruh data Anggota (members) eksisting memiliki akun terpadu agar 100% tampil di menu Akun & Pengguna
        $members = Member::query()->orderBy('id')->get();
        foreach ($members as $member) {
            $hasAccount = DB::table('users')
                ->where('member_id', $member->id)
                ->when(filled($member->code), fn ($q) => $q->orWhere('code', $member->code))
                ->exists();

            if (! $hasAccount) {
                MemberAccountSync::provisionAccountForMember($member, forcePasswordChange: true, resetExistingPassword: false);
            }
        }
    }

    public function down(): void
    {
        // Non-destruktif: tidak membalikkan email atau menghapus akun agar data produksi tetap aman.
    }
};

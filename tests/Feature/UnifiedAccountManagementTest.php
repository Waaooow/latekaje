<?php

namespace Tests\Feature;

use App\Filament\Resources\Loans\Pages\CreateLoan;
use App\Filament\Resources\Members\MemberResource;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\UserResource;
use App\Models\ActivityLog;
use App\Models\Group;
use App\Models\Member;
use App\Models\User;
use App\Services\MemberAccountSync;
use Livewire\Livewire;
use Tests\TestCase;

class UnifiedAccountManagementTest extends TestCase
{
    public function test_default_email_uses_smkw9_domain_and_member_nav_is_unified(): void
    {
        $this->assertFalse(MemberResource::shouldRegisterNavigation(), 'Menu Anggota terpisah harus disembunyikan');

        Group::firstOrCreate(['label' => 'X TJKT 1']);
        $member = Member::create([
            'code' => '998123',
            'name' => 'Siswa Domain SMKW9',
            'group' => 'X TJKT 1',
            'member_type' => Member::TYPE_STUDENT,
            'birth_date' => '2009-04-15',
            'aktif' => true,
        ]);

        $user = null;

        try {
            $user = MemberAccountSync::provisionAccountForMember($member);

            $this->assertSame('998123@smkw9jepara.sch.id', $user->email);
            $this->assertSame('users', $user->role);
            $this->assertSame($member->id, $user->member_id);
        } finally {
            $user?->delete();
            $member->delete();
        }
    }

    public function test_toolman_and_kkk_rbac_isolation_and_prakerin_promotion_demotion(): void
    {
        $superadmin = User::where('role', 'superadmin')->firstOrFail();

        $kkk = User::updateOrCreate(
            ['email' => 'uam-kkk@smkw9jepara.sch.id'],
            ['name' => 'KKK Uji Akun', 'code' => 'UAMKKK01', 'password' => 'secret1234', 'role' => 'admin', 'is_active' => true, 'must_change_password' => false],
        );
        $toolman = User::updateOrCreate(
            ['email' => 'uam-toolman@smkw9jepara.sch.id'],
            ['name' => 'Toolman Uji Akun', 'code' => 'UAMSTF01', 'password' => 'secret1234', 'role' => 'staff', 'is_active' => true, 'must_change_password' => false],
        );
        $prakerin = User::updateOrCreate(
            ['email' => 'uam-prakerin@smkw9jepara.sch.id'],
            ['name' => 'Prakerin Uji Akun', 'code' => 'UAMAST01', 'password' => 'secret1234', 'role' => 'assistant', 'is_active' => true, 'must_change_password' => false],
        );

        Group::firstOrCreate(['label' => 'XI TJKT 1']);
        $studentMember = Member::updateOrCreate(
            ['code' => 'UAMSTU01'],
            ['name' => 'Siswa Uji Promosi', 'group' => 'XI TJKT 1', 'member_type' => Member::TYPE_STUDENT, 'birth_date' => '2008-05-10', 'aktif' => true],
        );
        $studentUser = User::updateOrCreate(
            ['email' => 'uamstu01@smkw9jepara.sch.id'],
            [
                'name' => 'Siswa Uji Promosi',
                'code' => 'UAMSTU01',
                'member_id' => $studentMember->id,
                'password' => '10052008',
                'role' => 'users',
                'is_active' => true,
                'must_change_password' => false,
            ],
        );

        $createdByToolman = null;

        try {
            // 1. Prakerin & Peminjam ditolak 403 akses menu Akun & Pengguna
            $this->actingAs($prakerin)->get('/admin/user-resource/users')->assertForbidden();
            $this->flushSession();
            $this->actingAs($studentUser)->get('/admin/user-resource/users')->assertForbidden();

            // 2. Toolman: hanya melihat assistant & users (TIDAK melihat superadmin, KKK, Toolman)
            $this->flushSession();
            $this->actingAs($toolman);
            $this->get('/admin/user-resource/users')->assertOk()->assertSee('Siswa Uji Promosi');

            $visibleToToolman = UserResource::getEloquentQuery()->pluck('id')->all();
            $this->assertContains($studentUser->id, $visibleToToolman);
            $this->assertContains($prakerin->id, $visibleToToolman);
            $this->assertNotContains($superadmin->id, $visibleToToolman);
            $this->assertNotContains($kkk->id, $visibleToToolman);
            $this->assertNotContains($toolman->id, $visibleToToolman);

            // Toolman ditolak edit/hapus Super Admin, KKK, & Toolman lain; tidak boleh hapus permanen
            $this->assertFalse($toolman->can('update', $superadmin));
            $this->assertFalse($toolman->can('update', $kkk));
            $this->assertFalse($toolman->can('update', $toolman));
            $this->assertFalse($toolman->can('delete', $studentUser));

            // Toolman BOLEH buat akun peminjam baru (email otomatis @smkw9jepara.sch.id)
            Livewire::test(CreateUser::class)
                ->fillForm([
                    'name' => 'Siswa Baru Toolman',
                    'code' => 'UAMNEW01',
                    'email' => 'uamnew01@smkw9jepara.sch.id',
                    'role' => 'users',
                    'is_active' => true,
                    'member_type' => Member::TYPE_STUDENT,
                    'member_group' => 'XI TJKT 1',
                    'member_birth_date' => '2009-01-20',
                ])
                ->call('create')
                ->assertHasNoFormErrors();

            $createdByToolman = User::where('code', 'UAMNEW01')->firstOrFail();
            $this->assertSame('users', $createdByToolman->role);
            $this->assertSame('uamnew01@smkw9jepara.sch.id', $createdByToolman->email);
            $this->assertNotNull($createdByToolman->member_id);

            // Toolman BOLEH mempromosikan Siswa -> Admin Prakerin (member_id & kelas XI TJKT 1 tetap utuh!)
            Livewire::test(EditUser::class, ['record' => $studentUser->getRouteKey()])
                ->fillForm([
                    'role' => 'assistant',
                ])
                ->call('save')
                ->assertHasNoFormErrors();

            $studentUser->refresh();
            $this->assertSame('assistant', $studentUser->role);
            $this->assertSame($studentMember->id, $studentUser->member_id, 'promosi ke Prakerin tidak boleh menghapus tautan Member');
            $this->assertSame('XI TJKT 1', $studentUser->resolvedMember()?->group);

            // Toolman BOLEH menurunkan kembali Admin Prakerin -> Peminjam
            Livewire::test(EditUser::class, ['record' => $studentUser->getRouteKey()])
                ->fillForm([
                    'role' => 'users',
                ])
                ->call('save')
                ->assertHasNoFormErrors();

            $this->assertSame('users', $studentUser->fresh()->role);

            // Toolman TIDAK boleh eskalasi ke role staff / admin / superadmin
            $this->assertFalse(in_array('staff', \App\Policies\UserPolicy::assignableRoles($toolman), true));
            $this->assertFalse(in_array('admin', \App\Policies\UserPolicy::assignableRoles($toolman), true));
            $this->assertFalse(in_array('superadmin', \App\Policies\UserPolicy::assignableRoles($toolman), true));

            // 3. KKK: melihat semua kecuali Super Admin, boleh kelola Toolman/Prakerin/Peminjam, ditolak sentuh Super Admin
            $this->flushSession();
            $this->actingAs($kkk);
            $this->get('/admin/user-resource/users')->assertOk();

            $visibleToKkk = UserResource::getEloquentQuery()->pluck('id')->all();
            $this->assertNotContains($superadmin->id, $visibleToKkk);
            $this->assertContains($toolman->id, $visibleToKkk);
            $this->assertContains($studentUser->id, $visibleToKkk);

            $this->assertFalse($kkk->can('update', $superadmin));
            $this->assertFalse($kkk->can('delete', $superadmin));
            $this->assertTrue($kkk->can('update', $toolman));
            $this->assertTrue($kkk->can('delete', $studentUser));
        } finally {
            if ($createdByToolman) {
                $mId = $createdByToolman->member_id;
                ActivityLog::where('subject_type', 'User')->where('subject_id', $createdByToolman->id)->delete();
                $createdByToolman->delete();
                if ($mId) {
                    Member::whereKey($mId)->delete();
                }
            }
            ActivityLog::where('subject_type', 'User')->whereIn('subject_id', [$studentUser->id, $prakerin->id, $toolman->id, $kkk->id])->delete();
            $studentUser->delete();
            $studentMember->delete();
            $prakerin->delete();
            $toolman->delete();
            $kkk->delete();
        }
    }

    public function test_kkk_and_toolman_can_self_fill_borrower_in_checkout_cart(): void
    {
        $kkk = User::updateOrCreate(
            ['email' => 'uam-self-kkk@smkw9jepara.sch.id'],
            ['name' => 'Pak Lutfi KKK', 'code' => 'NIP198801', 'password' => 'secret1234', 'role' => 'admin', 'is_active' => true, 'must_change_password' => false],
        );
        $toolman = User::updateOrCreate(
            ['email' => 'uam-self-stf@smkw9jepara.sch.id'],
            ['name' => 'Mas Toolman', 'code' => 'KAR202001', 'password' => 'secret1234', 'role' => 'staff', 'is_active' => true, 'must_change_password' => false],
        );

        try {
            $this->actingAs($kkk);
            Livewire::test(CreateLoan::class)
                ->call('borrowForSelf')
                ->assertSet('borrowerName', 'Pak Lutfi KKK')
                ->assertSet('borrowerCode', 'NIP198801')
                ->assertSet('group', 'GURU');

            $this->flushSession();
            $this->actingAs($toolman);
            Livewire::test(CreateLoan::class)
                ->call('borrowForSelf')
                ->assertSet('borrowerName', 'Mas Toolman')
                ->assertSet('borrowerCode', 'KAR202001')
                ->assertSet('group', 'KARYAWAN');

            // Halaman Tentang Aplikasi v4 menyesuaikan hak akses & panduan tiap peran
            $this->get('/admin/about-app')
                ->assertOk()
                ->assertSee('Fitur & Menu Sesuai Hak Akses Anda', false)
                ->assertSee('Rotasi Admin Prakerin')
                ->assertSee('PHP Runtime')
                ->assertDontSee('ACL kustom');

            $this->flushSession();
            $this->actingAs($kkk)
                ->get('/admin/about-app')
                ->assertOk()
                ->assertSee('Sumber Anggaran & Barang Masuk')
                ->assertSee('Delegasi Toolman & Mode Ketat')
                ->assertDontSee('ACL kustom');

            $borrower = User::where('role', 'users')->where('is_active', true)->where('must_change_password', false)->first();
            if ($borrower) {
                $this->flushSession();
                $this->actingAs($borrower)
                    ->get('/admin/about-app')
                    ->assertOk()
                    ->assertSee('Pinjam Alat Mandiri via Kamera HP')
                    ->assertSee('Tata Tertib Peminjaman TJKT')
                    ->assertDontSee('PHP Runtime')
                    ->assertDontSee('Sumber Anggaran & Barang Masuk')
                    ->assertDontSee('Rotasi Admin Prakerin');
            }
        } finally {
            $kkk->delete();
            $toolman->delete();
        }
    }
}

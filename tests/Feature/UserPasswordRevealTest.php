<?php

namespace Tests\Feature;

use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/** Field password pengguna punya tombol mata (reveal) untuk melihat isinya. */
class UserPasswordRevealTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());
    }

    public function test_tombol_mata_pada_form_pengguna_baru(): void
    {
        Livewire::test(CreateUser::class)
            ->assertSee('isPasswordRevealed')
            ->assertSee('title="Show password"', false)
            ->assertSee("isPasswordRevealed ? 'text' : 'password'", false);
    }

    public function test_tombol_mata_pada_form_edit_pengguna(): void
    {
        $user = User::where('email', 'admin@honicel.co.id')->firstOrFail();

        Livewire::test(EditUser::class, ['record' => $user->getKey()])
            ->assertSee('isPasswordRevealed')
            ->assertSee('title="Show password"', false)
            ->assertSee("isPasswordRevealed ? 'text' : 'password'", false);
    }

    public function test_password_baru_dihashing_dan_kosong_tidak_mengubah(): void
    {
        $user = User::where('email', 'admin@honicel.co.id')->firstOrFail();
        $passwordLama = $user->password;

        // Edit tanpa mengisi password: hash lama tidak berubah.
        Livewire::test(EditUser::class, ['record' => $user->getKey()])
            ->set('data.name', 'Administrator ERP (ubah nama)')
            ->call('save');

        $user->refresh();
        $this->assertSame('Administrator ERP (ubah nama)', $user->name);
        $this->assertSame($passwordLama, $user->password);

        // Edit dengan mengisi password: disimpan sebagai hash, bukan teks
        // apa adanya.
        Livewire::test(EditUser::class, ['record' => $user->getKey()])
            ->set('data.password', 'rahasia-baru-9')
            ->call('save');

        $user->refresh();
        $this->assertNotSame('rahasia-baru-9', $user->password);
        $this->assertTrue(Hash::check('rahasia-baru-9', $user->password));
    }
}

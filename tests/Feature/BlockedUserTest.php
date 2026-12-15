<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BlockedUserTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(int $role = User::NASSAB, int $status = User::ACTIVE): User
    {
        return User::create([
            'name' => 'تست',
            'username' => 'test-' . Str::random(12),
            'password' => 'secret123',
            'status' => $status,
            'role' => $role,
        ]);
    }

    // سشن و گارد در تست بین درخواست‌ها باقی می‌مانند، ولی API واقعی سشن ندارد و فقط با توکن کار می‌کند
    private function forgetAuth(): void
    {
        $this->app['session']->flush();
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
    }

    private function login(User $user, string $password = 'secret123'): TestResponse
    {
        $this->forgetAuth();
        return $this->postJson('/api/user/login', ['username' => $user->username, 'password' => $password]);
    }

    // هر درخواست مثل یک درخواست واقعی، کاربر را دوباره از روی توکن می‌خواند
    private function as(string $token, string $method, string $uri, array $data = []): TestResponse
    {
        $this->forgetAuth();
        return $this->json($method, $uri, $data, ['Authorization' => "Bearer $token"]);
    }

    public function test_blocked_user_cannot_login(): void
    {
        $user = $this->makeUser(status: User::INACTIVE);

        $this->login($user)->assertStatus(422)->assertJson(['message' => 'شما اجازه دسترسی به سامانه را ندارید']);
        $this->assertSame(0, $user->tokens()->count());

        // بدون گذرواژه‌ی درست، مسدود بودن حساب اعلام نمی‌شود
        $this->login($user, 'wrong')->assertStatus(422)->assertJson(['message' => 'نام کاربری یا گذرواژه اشتباه می باشد']);
    }

    public function test_admin_can_block_logged_in_users_including_admins(): void
    {
        $admin = $this->login($this->makeUser(User::ADMIN))->assertOk()->json('data.token');

        foreach ([User::NASSAB, User::ADMIN] as $role) {
            $user = $this->makeUser($role);
            $token = $this->login($user)->assertOk()->json('data.token');
            $this->as($token, 'GET', '/api/user/show')->assertOk();

            $this->as($admin, 'POST', '/api/user/toggle-status', ['id' => $user->id])->assertOk();

            // همه‌ی درخواست‌های بعدی پیام مسدودی می‌گیرند
            foreach (range(1, 2) as $_)
                $this->as($token, 'GET', '/api/user/show')->assertStatus(401)
                    ->assertJson(['message' => 'شما اجازه دسترسی به سامانه را ندارید', 'blocked' => true]);

            // پس از رفع مسدودی، توکن قبلی معتبر نیست ولی ورود مجدد ممکن است
            $this->as($admin, 'POST', '/api/user/toggle-status', ['id' => $user->id])->assertOk();
            $this->as($token, 'GET', '/api/user/show')->assertStatus(401)->assertJsonMissing(['blocked' => true]);
            $this->login($user)->assertOk();
        }
    }

    public function test_admin_cannot_block_self(): void
    {
        $admin = $this->makeUser(User::ADMIN);
        $token = $this->login($admin)->json('data.token');

        $this->as($token, 'POST', '/api/user/toggle-status', ['id' => $admin->id])->assertStatus(422);
        $this->assertFalse($admin->fresh()->isBlocked());
    }

    public function test_non_admin_cannot_block(): void
    {
        $user = $this->makeUser();
        $token = $this->login($this->makeUser())->json('data.token');

        $this->as($token, 'POST', '/api/user/toggle-status', ['id' => $user->id])->assertStatus(403);
        $this->assertFalse($user->fresh()->isBlocked());
    }
}

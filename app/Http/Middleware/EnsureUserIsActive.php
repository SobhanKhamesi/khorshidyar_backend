<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * کاربری که توسط ادمین مسدود شده، با اولین درخواست بعدی از سامانه خارج می‌شود.
 *
 * توکن‌ها اینجا حذف نمی‌شوند (درخواست‌های همزمان صفحه به‌جای پیام مسدودی، خطای عمومی 401 می‌گرفتند)؛
 * حذف آن‌ها هنگام فعال کردن دوباره‌ی کاربر در UsersController::toggleStatus انجام می‌شود.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isBlocked()) {
            return response()->json([
                'message' => User::BLOCKED_MESSAGE,
                'blocked' => true,
            ], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}

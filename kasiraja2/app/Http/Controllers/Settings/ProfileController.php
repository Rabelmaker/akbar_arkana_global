<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(): View
    {
        return view('app');
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse|JsonResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return $request->expectsJson() ? response()->json($request->user()->only('id', 'name', 'email')) : to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        DB::transaction(function () use ($user): void {
            $lockedUser = $user->newQuery()->lockForUpdate()->findOrFail($user->getKey());
            abort_if(
                DB::table('tenants')->where('owner_id', $lockedUser->getKey())->exists(),
                409,
                __('Akun pemilik bisnis tidak dapat dihapus.'),
            );
            $codes=DB::table('referral_codes')->where('referrer_user_id',$lockedUser->id)->pluck('id');
            abort_if(DB::table('tenant_referrals')->whereIn('referral_code_id',$codes)->exists(),409,'Akun memiliki histori referral. Hubungi pengelola.');
            DB::table('referral_codes')->whereIn('id',$codes)->delete();
            $lockedUser->delete();
        });

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}

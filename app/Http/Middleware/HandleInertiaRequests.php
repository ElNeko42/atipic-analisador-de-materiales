<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
            ],
            'locale' => function () {
                return app()->getLocale();
            },
            'flash' => [
                'toastType' => fn() => $request->session()->get('toastType'),
                'toastMessage' => fn() => $request->session()->get('toastMessage'),
                'toastGroup' => fn() => $request->session()->get('toastGroup'),
            ],
            'credits' => [
                'used' => \App\Models\ChatTokenUsage::getUsedCredits(),
                'available' => \App\Models\ChatTokenUsage::getAvailableCredits(),
                'total' => \App\Models\ChatTokenUsage::TOTAL_CREDITS,
                'percentage' => round((\App\Models\ChatTokenUsage::getUsedCredits() / \App\Models\ChatTokenUsage::TOTAL_CREDITS) * 100, 2),
            ],
        ];
    }
}

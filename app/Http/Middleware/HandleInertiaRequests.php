<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'appName' => config('app.name', 'Engineering Kanban Workbench'),
            'portfolioUrl' => env('PORTFOLIO_URL', 'https://mukrim.my.id'),
            'locale' => app()->getLocale(),
        ]);
    }
}

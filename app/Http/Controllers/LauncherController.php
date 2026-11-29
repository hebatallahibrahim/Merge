<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Platform\Activity\LatestActivity;
use App\Platform\LauncherFigures;
use App\Platform\Search\PlatformSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * The first screen after signing in (merge mockup, screen 2): a card per
 * module the person may open. Someone with one module goes straight to it.
 */
final class LauncherController extends Controller
{
    public function __invoke(Request $request, LauncherFigures $figures, PlatformSearch $search, LatestActivity $activity): View|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $modules = $user->modules();

        if ($modules === []) {
            // Signed in but no role in either module: nothing to open.
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'Your account has no access yet. Ask an administrator for a role.');
        }

        if (count($modules) === 1) {
            return redirect()->to($modules[0]->url());
        }

        // The search box above the cards looks across both modules.
        $query = trim((string) $request->query('q', ''));

        return view('platform.launcher', [
            'user' => $user,
            'query' => $query,
            'searched' => mb_strlen($query) >= PlatformSearch::MIN_LENGTH,
            'results' => $search->search($query, $user),
            'activity' => $activity->for($user),
            'cards' => array_map(fn ($module) => $figures->for($module, $user), $modules),
        ]);
    }
}

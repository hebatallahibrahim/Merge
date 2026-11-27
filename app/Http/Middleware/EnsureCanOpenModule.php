<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Platform\Module;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For a module's routes outside its Filament panel (printing, files). The
 * panels check this themselves; these routes only knew "signed in", which
 * since the merge includes people with no role in that module.
 */
final class EnsureCanOpenModule
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->canOpen(Module::from($module)), 403);

        return $next($request);
    }
}

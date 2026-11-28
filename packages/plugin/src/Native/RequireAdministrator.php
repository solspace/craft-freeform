<?php

namespace Solspace\Freeform\Native;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

use function CraftCms\Cms\currentUser;

final class RequireAdministrator
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(currentUser()?->isAdmin(), 403);

        return $next($request);
    }
}

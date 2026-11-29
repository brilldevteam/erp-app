<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    /**
     * Home of the workspace navigation: the apps the user may open. The apps and pages are built in the browser
     * from the same permission-filtered menu the sidebar already uses, so nothing is exposed that the menu would not show.
     */
    public function index(): Response
    {
        return Inertia::render('workspace/home');
    }
}

<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class RoadmapPlaceholderController extends Controller
{
    public function studyPlans(): View
    {
        return view('roadmap.study-plans');
    }

    public function resources(): View
    {
        return view('roadmap.resources');
    }

    public function hub(): View
    {
        return view('roadmap.hub');
    }

    public function aiTutor(): View
    {
        return view('roadmap.ai-tutor');
    }
}

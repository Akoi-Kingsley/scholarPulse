<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Discussion;
use App\Models\DiscussionReply;
use App\Models\SharedMaterial;
use App\Models\UserNotification;
use App\Services\CourseResourceFetcherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentHubController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $activeTab = $request->string('tab', 'discussions')->toString();
        if (! in_array($activeTab, ['discussions', 'vault'], true)) {
            $activeTab = 'discussions';
        }

        $enrolledCourses = Course::query()
            ->whereHas('academicTerm', fn ($q) => $q->where('user_id', $user->id))
            ->with('academicTerm')
            ->get()
            ->sortByDesc(fn (Course $c) => ($c->academicTerm->is_current ? 10000 : 0) + ($c->academicTerm->level * 10) + $c->academicTerm->semester)
            ->unique(fn (Course $c) => CourseResourceFetcherService::normalizeCourseCode($c->code))
            ->values();

        $enrolledCodes = $enrolledCourses
            ->map(fn (Course $c) => CourseResourceFetcherService::normalizeCourseCode($c->code))
            ->unique()
            ->values()
            ->all();

        // Tab 1: Discussions query
        $scope = $request->string('scope', ! empty($enrolledCodes) ? 'enrolled' : 'all')->toString();
        $courseFilter = $request->string('course')->trim()->toString();
        $tagFilter = $request->string('tag')->trim()->toString();

        $discussionsQuery = Discussion::query()
            ->with(['user', 'replies.user'])
            ->withCount('replies')
            ->orderByDesc('is_resolved')
            ->orderByDesc('upvotes')
            ->latest();

        if ($courseFilter !== '') {
            $normalizedFilter = CourseResourceFetcherService::normalizeCourseCode($courseFilter);
            $discussionsQuery->where('normalized_course_code', 'like', "%{$normalizedFilter}%");
        } elseif ($scope === 'enrolled' && ! empty($enrolledCodes)) {
            $discussionsQuery->whereIn('normalized_course_code', $enrolledCodes);
        }

        if ($tagFilter !== '' && $tagFilter !== 'all') {
            $discussionsQuery->where('tag', $tagFilter);
        }

        $discussions = $discussionsQuery->get();

        // Tab 2: Past Questions & Summary Notes Vault query
        $vaultCourse = $request->string('vault_course')->trim()->toString();
        $vaultInstitution = $request->string('institution')->trim()->toString();
        $vaultType = $request->string('material_type')->trim()->toString();
        $vaultYear = $request->string('academic_year')->trim()->toString();

        $materialsQuery = SharedMaterial::query()
            ->with('user')
            ->orderByDesc('upvotes')
            ->orderByDesc('downloads_count')
            ->latest();

        if ($vaultCourse !== '') {
            $normalizedVault = CourseResourceFetcherService::normalizeCourseCode($vaultCourse);
            $materialsQuery->where('normalized_course_code', 'like', "%{$normalizedVault}%");
        }
        if ($vaultInstitution !== '' && $vaultInstitution !== 'all') {
            $materialsQuery->where('institution', $vaultInstitution);
        }
        if ($vaultType !== '' && $vaultType !== 'all') {
            $materialsQuery->where('material_type', $vaultType);
        }
        if ($vaultYear !== '' && $vaultYear !== 'all') {
            $materialsQuery->where('academic_year', $vaultYear);
        }

        $materials = $materialsQuery->get();

        $institutions = SharedMaterial::query()->distinct()->orderBy('institution')->pluck('institution');
        $academicYears = SharedMaterial::query()->distinct()->orderByDesc('academic_year')->pluck('academic_year');

        return view('hub.index', [
            'user' => $user,
            'activeTab' => $activeTab,
            'enrolledCourses' => $enrolledCourses,
            'enrolledCodes' => $enrolledCodes,
            'discussions' => $discussions,
            'materials' => $materials,
            'institutions' => $institutions,
            'academicYears' => $academicYears,
            'filters' => [
                'scope' => $scope,
                'course' => $courseFilter,
                'tag' => $tagFilter ?: 'all',
                'vault_course' => $vaultCourse,
                'institution' => $vaultInstitution ?: 'all',
                'material_type' => $vaultType ?: 'all',
                'academic_year' => $vaultYear ?: 'all',
            ],
        ]);
    }

    public function storeDiscussion(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'course_code' => ['required', 'string', 'max:32'],
            'tag' => ['required', 'string', Rule::in(['question', 'concept_breakdown', 'exam_tip', 'study_group'])],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
        ]);

        $normalized = CourseResourceFetcherService::normalizeCourseCode($validated['course_code']);

        $request->user()->discussions()->create([
            'normalized_course_code' => $normalized,
            'tag' => $validated['tag'],
            'title' => trim($validated['title']),
            'body' => trim($validated['body']),
        ]);

        return redirect()
            ->route('hub.index', ['tab' => 'discussions'])
            ->with('status', "Posted discussion in {$normalized}.");
    }

    public function storeReply(Request $request, Discussion $discussion): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:10000'],
        ]);

        $discussion->replies()->create([
            'user_id' => $request->user()->id,
            'body' => trim($validated['body']),
        ]);

        // Notify the discussion author when someone else replies
        if ($discussion->user_id !== $request->user()->id) {
            UserNotification::create([
                'user_id' => $discussion->user_id,
                'type' => 'discussion_reply',
                'title' => "New reply in {$discussion->normalized_course_code}",
                'message' => "{$request->user()->name} replied to \"{$discussion->title}\"",
                'action_url' => route('hub.index', ['tab' => 'discussions', 'course' => $discussion->normalized_course_code]),
            ]);
        }

        return redirect()
            ->route('hub.index', ['tab' => 'discussions'])
            ->with('status', 'Reply posted to thread.');
    }

    public function upvoteDiscussion(Request $request, Discussion $discussion): JsonResponse|RedirectResponse
    {
        $discussion->increment('upvotes');
        $discussion->refresh();

        if ($request->expectsJson()) {
            return response()->json(['upvotes' => $discussion->upvotes]);
        }

        return redirect()->back();
    }

    public function upvoteReply(Request $request, DiscussionReply $reply): JsonResponse|RedirectResponse
    {
        $reply->increment('upvotes');
        $reply->refresh();

        if ($request->expectsJson()) {
            return response()->json(['upvotes' => $reply->upvotes]);
        }

        return redirect()->back();
    }

    public function verifySolution(Request $request, DiscussionReply $reply): JsonResponse|RedirectResponse
    {
        $reply->load('discussion');
        abort_unless($reply->discussion->user_id === $request->user()->id, 403);

        $nextState = ! $reply->is_verified_solution;

        if ($nextState) {
            $reply->discussion->replies()->where('id', '!=', $reply->id)->update(['is_verified_solution' => false]);
        }

        $reply->update(['is_verified_solution' => $nextState]);

        $isResolved = $reply->discussion->replies()->where('is_verified_solution', true)->exists();
        $reply->discussion->update(['is_resolved' => $isResolved]);

        // Notify the reply author when their answer is marked Verified Solution
        if ($nextState && $reply->user_id !== $request->user()->id) {
            UserNotification::create([
                'user_id' => $reply->user_id,
                'type' => 'verified_solution',
                'title' => 'Your reply was marked Verified Solution!',
                'message' => "{$request->user()->name} verified your answer in {$reply->discussion->normalized_course_code}: \"{$reply->discussion->title}\"",
                'action_url' => route('hub.index', ['tab' => 'discussions', 'course' => $reply->discussion->normalized_course_code]),
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'reply_id' => $reply->id,
                'is_verified_solution' => $nextState,
                'is_resolved' => $isResolved,
            ]);
        }

        return redirect()
            ->route('hub.index', ['tab' => 'discussions'])
            ->with('status', $nextState ? 'Marked reply as Verified Solution.' : 'Unmarked Verified Solution.');
    }

    public function storeMaterial(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'course_code' => ['required', 'string', 'max:32'],
            'institution' => ['nullable', 'string', 'max:255'],
            'academic_year' => ['required', 'string', 'max:32'],
            'material_type' => ['required', 'string', Rule::in(['past_question', 'marking_scheme', 'lecture_notes', 'summary_sheet'])],
            'title' => ['required', 'string', 'max:255'],
            'file' => ['required', 'file', 'mimes:pdf,docx,png,jpg,jpeg', 'max:10240'],
        ], [
            'file.max' => 'Uploaded files must be 10MB or smaller.',
            'file.mimes' => 'Accepted formats: PDF, DOCX, PNG, or JPG.',
        ]);

        $file = $request->file('file');
        $path = $file->store('shared_materials', 'public');
        $sizeKb = max(1, (int) ceil(($file->getSize() ?: 1024) / 1024));

        $normalized = CourseResourceFetcherService::normalizeCourseCode($validated['course_code']);
        $institution = trim((string) ($validated['institution'] ?: $request->user()->institution ?: 'General University'));

        $request->user()->sharedMaterials()->create([
            'normalized_course_code' => $normalized,
            'institution' => $institution,
            'academic_year' => trim($validated['academic_year']),
            'material_type' => $validated['material_type'],
            'title' => trim($validated['title']),
            'file_path' => $path,
            'file_size_kb' => $sizeKb,
            'downloads_count' => 0,
            'upvotes' => 0,
        ]);

        return redirect()
            ->route('hub.index', ['tab' => 'vault'])
            ->with('status', "Uploaded \"{$validated['title']}\" to the Past Questions Vault.");
    }

    public function downloadMaterial(SharedMaterial $sharedMaterial): StreamedResponse|RedirectResponse
    {
        if (! Storage::disk('public')->exists($sharedMaterial->file_path)) {
            return redirect()
                ->route('hub.index', ['tab' => 'vault'])
                ->with('status', 'The requested file is no longer available in storage.');
        }

        $sharedMaterial->increment('downloads_count');

        $extension = pathinfo($sharedMaterial->file_path, PATHINFO_EXTENSION) ?: 'pdf';
        $safeName = preg_replace('/[^A-Za-z0-9_\- ]/', '', $sharedMaterial->title) ?: 'material';

        return Storage::disk('public')->download(
            $sharedMaterial->file_path,
            "{$sharedMaterial->normalized_course_code} - {$safeName}.{$extension}"
        );
    }

    public function upvoteMaterial(Request $request, SharedMaterial $sharedMaterial): JsonResponse|RedirectResponse
    {
        $sharedMaterial->increment('upvotes');
        $sharedMaterial->refresh();

        if ($request->expectsJson()) {
            return response()->json(['upvotes' => $sharedMaterial->upvotes]);
        }

        return redirect()->back();
    }

    public function destroyDiscussion(Request $request, Discussion $discussion): RedirectResponse
    {
        abort_unless($request->user()->is_admin || $discussion->user_id === $request->user()->id, 403);

        $discussion->delete();

        return redirect()
            ->route('hub.index', ['tab' => 'discussions'])
            ->with('status', 'Discussion removed.');
    }

    public function destroyMaterial(Request $request, SharedMaterial $sharedMaterial): RedirectResponse
    {
        abort_unless($request->user()->is_admin || $sharedMaterial->user_id === $request->user()->id, 403);

        if ($sharedMaterial->file_path && Storage::disk('public')->exists($sharedMaterial->file_path)) {
            Storage::disk('public')->delete($sharedMaterial->file_path);
        }

        $sharedMaterial->delete();

        return redirect()
            ->route('hub.index', ['tab' => 'vault'])
            ->with('status', 'Shared file removed from vault.');
    }
}

<?php

use App\Http\Controllers\AcademicRecordController;
use App\Http\Controllers\AiTutorController;
use App\Http\Controllers\Auth\DemoAuthController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\CourseOutlineController;
use App\Http\Controllers\CourseResourceController;
use App\Http\Controllers\CourseSearchController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExamScheduleController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicProfileController;
use App\Http\Controllers\StudentHubController;
use App\Http\Controllers\StudyMilestoneController;
use App\Http\Controllers\StudyPlanController;
use App\Http\Controllers\StudySessionController;
use App\Http\Controllers\TimetableController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (auth()->check()) {
        return auth()->user()->onboarding_completed
            ? redirect()->route('dashboard')
            : redirect()->route('onboarding.show');
    }

    return view('welcome');
})->name('home');

Route::get('/demo-login', [DemoAuthController::class, 'login'])->name('demo.login');
Route::view('/offline', 'offline')->name('offline');

Route::middleware('guest')->group(function () {
    Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])->name('auth.google');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');
});

Route::middleware('auth')->group(function () {
    Route::get('/onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
    Route::post('/onboarding', [OnboardingController::class, 'store'])->name('onboarding.store');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware(['auth', 'onboarded'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/search/course', [CourseSearchController::class, 'search'])->name('search.course');

    // Sprint 1: Academic Records & What-If Scenario Planner
    Route::get('/academics', [AcademicRecordController::class, 'index'])->name('academics.index');
    Route::post('/academics/terms', [AcademicRecordController::class, 'storeTerm'])->name('academics.terms.store');
    Route::patch('/academics/terms/{academicTerm}', [AcademicRecordController::class, 'updateTerm'])->name('academics.terms.update');
    Route::patch('/academics/terms/{academicTerm}/current', [AcademicRecordController::class, 'setCurrentTerm'])->name('academics.terms.current');
    Route::delete('/academics/terms/{academicTerm}', [AcademicRecordController::class, 'destroyTerm'])->name('academics.terms.destroy');

    Route::post('/academics/terms/{academicTerm}/courses', [AcademicRecordController::class, 'storeCourse'])->name('academics.courses.store');
    Route::post('/academics/terms/{academicTerm}/courses/bulk', [AcademicRecordController::class, 'bulkStoreCourses'])->name('academics.courses.bulk-store');
    Route::patch('/academics/courses/{course}', [AcademicRecordController::class, 'updateCourse'])->name('academics.courses.update');
    Route::patch('/academics/courses/{course}/quick-grade', [AcademicRecordController::class, 'quickUpdateGrade'])->name('academics.courses.quick-grade');
    Route::delete('/academics/courses/{course}', [AcademicRecordController::class, 'destroyCourse'])->name('academics.courses.destroy');
    Route::post('/academics/simulator/commit', [AcademicRecordController::class, 'commitSimulation'])->name('academics.simulator.commit');
    Route::post('/academics/simulator/commit-scenario', [AcademicRecordController::class, 'commitScenario'])->name('academics.simulator.commit-scenario');
    Route::post('/academics/prior-baseline', [AcademicRecordController::class, 'savePriorBaseline'])->name('academics.prior-baseline.save');
    Route::post('/academics/bulk-paste', [AcademicRecordController::class, 'bulkPasteResults'])->name('academics.bulk-paste');
    Route::post('/academics/new-semester', [AcademicRecordController::class, 'startNewSemester'])->name('academics.new-semester');

    // Sprint 2: Study Plans, Milestones, Exam Countdowns & Focus Sessions
    Route::get('/study-plans', [StudyPlanController::class, 'index'])->name('study-plans.index');
    Route::post('/study-plans', [StudyPlanController::class, 'store'])->name('study-plans.store');
    Route::get('/study-plans/{studyPlan}', [StudyPlanController::class, 'show'])->name('study-plans.show');
    Route::get('/study-plans/{studyPlan}/download', [StudyPlanController::class, 'downloadOutline'])->name('study-plans.download');
    Route::patch('/study-plans/{studyPlan}', [StudyPlanController::class, 'update'])->name('study-plans.update');
    Route::delete('/study-plans/{studyPlan}', [StudyPlanController::class, 'destroy'])->name('study-plans.destroy');

    Route::post('/study-plans/{studyPlan}/milestones', [StudyMilestoneController::class, 'store'])->name('study-milestones.store');
    Route::patch('/study-milestones/{studyMilestone}/toggle', [StudyMilestoneController::class, 'toggle'])->name('study-milestones.toggle');
    Route::patch('/study-milestones/{studyMilestone}/catchup', [StudyMilestoneController::class, 'toggleCatchup'])->name('study-milestones.catchup');
    Route::patch('/study-milestones/{studyMilestone}/clear-catchup', [StudyMilestoneController::class, 'clearCatchup'])->name('study-milestones.clear-catchup');
    Route::patch('/study-milestones/{studyMilestone}', [StudyMilestoneController::class, 'update'])->name('study-milestones.update');
    Route::delete('/study-milestones/{studyMilestone}', [StudyMilestoneController::class, 'destroy'])->name('study-milestones.destroy');

    Route::post('/exam-schedules', [ExamScheduleController::class, 'store'])->name('exam-schedules.store');
    Route::delete('/exam-schedules/{examSchedule}', [ExamScheduleController::class, 'destroy'])->name('exam-schedules.destroy');

    Route::post('/study-sessions', [StudySessionController::class, 'store'])->name('study-sessions.store');

    // Sprint 3: Automated Course Resource Library & Syllabus-Driven Outline Engine
    Route::get('/resources', [CourseResourceController::class, 'index'])->name('resources.index');
    Route::post('/resources/courses', [CourseResourceController::class, 'storeCourse'])->name('resources.courses.store');
    Route::post('/resources/fetch/{course}', [CourseResourceController::class, 'fetchAjax'])->name('resources.fetch.ajax');
    Route::post('/resources/custom-link/{course}', [CourseResourceController::class, 'storeCustomLink'])->name('resources.custom-link.store');
    Route::post('/resources/refresh', [CourseResourceController::class, 'refresh'])->name('resources.refresh');
    Route::post('/resources/{courseResource}/bookmark', [CourseResourceController::class, 'toggleBookmark'])->name('resources.bookmark');
    Route::post('/resources/{courseResource}/upvote', [CourseResourceController::class, 'upvote'])->name('resources.upvote');
    Route::post('/resources/{courseResource}/attach-milestone', [CourseResourceController::class, 'attachToMilestone'])->name('resources.attach-milestone');
    Route::post('/courses/{course}/outline', [CourseOutlineController::class, 'store'])->name('courses.outline.store');
    Route::post('/courses/{course}/outline/sync-study-plan', [CourseOutlineController::class, 'syncStudyPlan'])->name('courses.outline.sync-study-plan');

    // Sprint 3: Student Interaction Hub & Past Questions Vault
    Route::get('/hub', [StudentHubController::class, 'index'])->name('hub.index');
    Route::post('/hub/discussions', [StudentHubController::class, 'storeDiscussion'])->name('hub.discussions.store');
    Route::delete('/hub/discussions/{discussion}', [StudentHubController::class, 'destroyDiscussion'])->name('hub.discussions.destroy');
    Route::post('/hub/discussions/{discussion}/replies', [StudentHubController::class, 'storeReply'])->name('hub.discussions.reply');
    Route::post('/hub/discussions/{discussion}/upvote', [StudentHubController::class, 'upvoteDiscussion'])->name('hub.discussions.upvote');
    Route::post('/hub/replies/{reply}/upvote', [StudentHubController::class, 'upvoteReply'])->name('hub.replies.upvote');
    Route::patch('/hub/replies/{reply}/verify', [StudentHubController::class, 'verifySolution'])->name('hub.replies.verify');

    Route::post('/hub/materials', [StudentHubController::class, 'storeMaterial'])->name('hub.materials.store');
    Route::get('/hub/materials/{sharedMaterial}/download', [StudentHubController::class, 'downloadMaterial'])->name('hub.materials.download');
    Route::post('/hub/materials/{sharedMaterial}/upvote', [StudentHubController::class, 'upvoteMaterial'])->name('hub.materials.upvote');
    Route::delete('/hub/materials/{sharedMaterial}', [StudentHubController::class, 'destroyMaterial'])->name('hub.materials.destroy');

    // Public Student Profiles & In-App Notifications
    Route::get('/students/{user}', [PublicProfileController::class, 'show'])->name('students.show');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead'])->name('notifications.mark-all-read');

    // Sprint 4: Weekly Lecture Timetable & Live Up-Next Tracker
    Route::get('/timetable', [TimetableController::class, 'index'])->name('timetable.index');
    Route::get('/timetable/check-conflict', [TimetableController::class, 'checkConflict'])->name('timetable.check-conflict');
    Route::post('/timetable', [TimetableController::class, 'store'])->name('timetable.store');
    Route::delete('/timetable/{classSchedule}', [TimetableController::class, 'destroy'])->name('timetable.destroy');

    // Sprint 4: Course-Aware AI Tutor Studio
    Route::get('/ai-tutor', [AiTutorController::class, 'index'])->name('ai-tutor.index');
    Route::post('/ai-tutor/ask', [AiTutorController::class, 'ask'])->name('ai-tutor.ask');
    Route::post('/ai-tutor/quiz', [AiTutorController::class, 'generateQuiz'])->name('ai-tutor.quiz');
    Route::post('/ai-tutor/quiz/{aiTutorSession}/submit', [AiTutorController::class, 'submitQuiz'])->name('ai-tutor.quiz.submit');
    Route::post('/ai-tutor/diagram', [AiTutorController::class, 'generateDiagram'])->name('ai-tutor.diagram');
    Route::post('/ai-tutor/audio', [AiTutorController::class, 'generateAudio'])->name('ai-tutor.audio');
    Route::get('/ai-tutor/sessions/{aiTutorSession}', [AiTutorController::class, 'showSession'])->name('ai-tutor.sessions.show');
    Route::delete('/ai-tutor/sessions/{aiTutorSession}', [AiTutorController::class, 'destroySession'])->name('ai-tutor.sessions.destroy');
});

require __DIR__.'/auth.php';

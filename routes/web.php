<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\EnrollmentController;
use App\Http\Controllers\Admin\CourseController;
use App\Http\Controllers\Admin\CosmicWordSearchController;
use App\Http\Controllers\Admin\ChatController;
use App\Http\Controllers\Admin\PersonalityController;
use App\Http\Controllers\Admin\PlayerController;
use App\Http\Controllers\Api\ImageController;
use App\Http\Controllers\Admin\FactController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\ArticleController;
use App\Http\Controllers\Admin\VideoController;
use App\Http\Controllers\Api\AppInstallController;
use App\Http\Controllers\Admin\UserActivityController;

Route::get('/', function () {
    return redirect('/login');
});

// Auth Routes
Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->name('login.post');

Route::get('/forgot-password', function () {
    return view('auth.forgot-password');
})->name('password.request');

Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

Route::get('/dashboard', function () {
    return redirect('/admin/dashboard');
})->middleware(['auth', 'firebase.auth'])->name('dashboard.redirect');

// Public admin API (no auth)
Route::prefix('admin')->group(function () {
    Route::get('/api/personalities', [PersonalityController::class, 'fetchPersonalities'])
        ->name('public.api.personalities');
    Route::get('/api/personalities/{id}', [PersonalityController::class, 'getPersonality'])
        ->name('public.api.personality.get');
});

// Admin Routes (Protected)
Route::middleware(['auth', 'firebase.auth'])->prefix('admin')->name('admin.')->group(function () {

    Route::post('/api/images/upload', [ImageController::class, 'upload']);

    // admin dashboard routes
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/api/dashboard/stats', [DashboardController::class, 'getStats'])->name('api.stats');
    Route::get('/api/analytics', [DashboardController::class, 'getAnalytics'])->name('api.analytics');
    Route::get('/api/distribution', [DashboardController::class, 'getDistribution'])->name('api.distribution');
    Route::get('/api/dashboard/activity', [DashboardController::class, 'getActivity'])->name('api.activity');

    // app install stats
    Route::get('/api/apps/installs', [AppInstallController::class, 'stats'])->name('api.apps.installs');
    // app install
    Route::get('/api/apps/stats', [AppInstallController::class, 'stats'])->name('api.apps.stats');

    // user routes
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/api/users', [UserController::class, 'fetchUsers'])->name('api.users');
    Route::get('/api/users/{id}', [UserController::class, 'getUser'])->name('api.user.get');
    Route::post('/api/users', [UserController::class, 'store'])->name('api.users.store');
    Route::put('/api/users/{id}', [UserController::class, 'update'])->name('api.users.update');
    Route::delete('/api/users/{id}', [UserController::class, 'destroy'])->name('api.users.delete');

    // enrollment routes
    Route::get('/enrollments', [EnrollmentController::class, 'index'])->name('enrollments.index');
    Route::get('/api/enrollments', [EnrollmentController::class, 'fetchEnrollments'])->name('api.enrollments');

    // course routes
    Route::get('/courses', [CourseController::class, 'index'])->name('courses.index');
    Route::get('/api/courses', [CourseController::class, 'fetchCourses'])->name('api.courses');
    Route::get('/api/courses/{id}', [CourseController::class, 'getCourse'])->name('api.course.get');
    Route::post('/api/courses', [CourseController::class, 'store'])->name('api.courses.store');
    Route::put('/api/courses/{id}', [CourseController::class, 'update'])->name('api.courses.update');
    Route::delete('/api/courses/{id}', [CourseController::class, 'destroy'])->name('api.courses.delete');

    // lesson routes
    Route::get('/courses/{courseId}/lessons', [CourseController::class, 'showLessons'])->name('courses.lessons');
    Route::get('/api/courses/{courseId}/lessons', [CourseController::class, 'fetchLessons'])->name('api.lessons.fetch');
    Route::get('/api/courses/{courseId}/lessons/{lessonId}', [CourseController::class, 'getLesson'])->name('api.lesson.get');
    Route::post('/api/lessons', [CourseController::class, 'storeLesson'])->name('api.lessons.store');
    Route::put('/api/courses/{courseId}/lessons/{lessonId}', [CourseController::class, 'updateLesson'])->name('api.lessons.update');
    Route::delete('/api/courses/{courseId}/lessons/{lessonId}', [CourseController::class, 'destroyLesson'])->name('api.lessons.delete');

    // cosmic word search routes
    Route::get('/cosmic', [CosmicWordSearchController::class, 'index'])->name('cosmic.index');
    Route::get('/api/cosmic/progress', [CosmicWordSearchController::class, 'fetchProgress'])->name('api.cosmic.progress');
    Route::get('/api/cosmic/progress/{userId}', [CosmicWordSearchController::class, 'getUserProgress'])->name('api.cosmic.user');

    // chat routes
    Route::get('/chats', [ChatController::class, 'index'])->name('chats.index');
    Route::get('/api/chats', [ChatController::class, 'fetchChats'])->name('api.chats');
    Route::get('/api/chats/{id}', [ChatController::class, 'getChat'])->name('api.chat.get');

    // Personality Routes
    Route::get('/personalities', [PersonalityController::class, 'index'])->name('personalities.index');
    Route::post('/api/personalities', [PersonalityController::class, 'store'])->name('api.personalities.store');
    Route::put('/api/personalities/{id}', [PersonalityController::class, 'update'])->name('api.personalities.update');
    Route::delete('/api/personalities/{id}', [PersonalityController::class, 'destroy'])->name('api.personalities.delete');

    // Player Routes
    Route::get('/players', [PlayerController::class, 'index'])->name('players.index');
    Route::get('/api/players', [PlayerController::class, 'fetchPlayers'])->name('api.players');
    Route::get('/api/players/{id}', [PlayerController::class, 'getPlayer'])->name('api.player.get');
    Route::put('/api/players/{id}', [PlayerController::class, 'update'])->name('api.players.update');
    Route::delete('/api/players/{id}', [PlayerController::class, 'destroy'])->name('api.players.delete');

    // Fact Routes
    Route::get('/facts', [FactController::class, 'index'])->name('facts.index');
    Route::get('/api/facts/categories', [FactController::class, 'fetchCategories'])->name('api.facts.categories');
    Route::get('/api/facts', [FactController::class, 'fetchFacts'])->name('api.facts');
    Route::post('/api/facts', [FactController::class, 'store'])->name('api.facts.store');
    Route::get('/api/facts/{id}', [FactController::class, 'getFact'])->name('api.fact.get');
    Route::put('/api/facts/{id}', [FactController::class, 'update'])->name('api.facts.update');
    Route::delete('/api/facts/{id}', [FactController::class, 'destroy'])->name('api.facts.delete');

    // Notification Routes
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/api/notifications', [NotificationController::class, 'fetchNotifications'])->name('api.notifications');
    Route::get('/api/notifications/{id}', [NotificationController::class, 'getNotification'])->name('api.notification.get');
    Route::post('/api/notifications', [NotificationController::class, 'store'])->name('api.notifications.store');
    Route::put('/api/notifications/{id}', [NotificationController::class, 'update'])->name('api.notifications.update');
    Route::delete('/api/notifications/{id}', [NotificationController::class, 'destroy'])->name('api.notifications.delete');

    // Article Routes
    Route::get('/articles', [ArticleController::class, 'index'])->name('articles.index');
    Route::get('/api/articles/wordpress', [ArticleController::class, 'fetchFromWordPress'])->name('api.articles.wordpress');
    Route::get('/api/articles', [ArticleController::class, 'fetchArticles'])->name('api.articles');
    Route::get('/api/articles/{id}', [ArticleController::class, 'getArticle'])->name('api.article.get');
    Route::post('/api/articles', [ArticleController::class, 'store'])->name('api.articles.store');
    Route::put('/api/articles/{id}', [ArticleController::class, 'update'])->name('api.articles.update');
    Route::delete('/api/articles/{id}', [ArticleController::class, 'destroy'])->name('api.articles.delete');
    Route::post('/api/articles/{id}/rename', [ArticleController::class, 'rename'])->name('api.articles.rename');

    // Video Routes
    Route::get('/videos', [VideoController::class, 'index'])->name('videos.index');
    Route::get('/api/videos/courses', [VideoController::class, 'fetchCourses'])->name('api.videos.courses');
    Route::get('/api/videos/lessons', [VideoController::class, 'fetchLessons']);
    Route::get('/api/videos', [VideoController::class, 'fetchVideos'])->name('api.videos');
    Route::post('/api/videos/upload', [VideoController::class, 'upload'])->name('api.videos.upload');
    Route::get('/api/videos/{id}', [VideoController::class, 'getVideo'])->name('api.videos.get');
    Route::post('/api/videos/{id}/replace', [VideoController::class, 'replaceVideo'])->name('api.videos.replace');
    Route::delete('/api/videos/{id}', [VideoController::class, 'destroy'])->name('api.videos.delete');

Route::get('/user-activities',                  [UserActivityController::class, 'index'])->name('user-activities.index');
Route::get('/api/user-activities/report',       [UserActivityController::class, 'fetchReport'])->name('user-activities.report');
Route::get('/api/user-activities/export/excel', [UserActivityController::class, 'exportExcel'])->name('user-activities.export.excel');
Route::get('/api/user-activities/export/pdf',   [UserActivityController::class, 'exportPdf'])->name('user-activities.export.pdf');

Route::get('/game-activities',                  [UserActivityController::class, 'gameActivities'])->name('game-activities.index');
Route::get('/api/game-activities/report',       [UserActivityController::class, 'fetchGameReport'])->name('game-activities.report');
});

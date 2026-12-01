<?php

use App\Http\Controllers\AdminAccountController;
use App\Http\Controllers\AdminNotificationController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\ArchivedCapstoneController;
use App\Http\Controllers\GroupCapstoneSubmissionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RepositoryController;
use App\Http\Controllers\SimilarityController;
use App\Http\Controllers\StudentCapstoneSubmissionController;
use App\Http\Controllers\StudentMasterlistController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Routes for the Logitrack web application.
|
*/

Route::get('/', function () {
    return view('welcome');
})->name('welcome');

Route::middleware(['auth', 'active'])->group(function () {

    Route::get('/dashboard', [RepositoryController::class, 'index'])->name('dashboard');

    /* Profile */
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    /* Student Routes */
    Route::get('/student/submissions/create', [StudentCapstoneSubmissionController::class, 'create'])
        ->middleware('student.role')
        ->name('student.submissions.create');
    Route::post('/student/submissions', [StudentCapstoneSubmissionController::class, 'store'])
        ->middleware('student.role')
        ->name('student.submissions.store');
    Route::put('/student/submissions/{submission}', [StudentCapstoneSubmissionController::class, 'update'])
        ->middleware('student.role')
        ->name('student.submissions.update');
    Route::get('/student/group-submissions/create', [GroupCapstoneSubmissionController::class, 'create'])
        ->middleware('student.role')
        ->name('student.group-submissions.create');
    Route::post('/student/group-submissions', [GroupCapstoneSubmissionController::class, 'store'])
        ->middleware('student.role')
        ->name('student.group-submissions.store');
    Route::get('/admin/group-submissions', [GroupCapstoneSubmissionController::class, 'index'])
        ->middleware('admin')
        ->name('admin.group-submissions.index');
    Route::patch('/admin/group-submissions/submission-window', [GroupCapstoneSubmissionController::class, 'updateSubmissionWindow'])
        ->middleware('admin')
        ->name('admin.group-submissions.submission-window');
    Route::patch('/admin/group-submissions/submission-window/toggle', [GroupCapstoneSubmissionController::class, 'toggleSubmissionWindow'])
        ->middleware('admin')
        ->name('admin.group-submissions.toggle-submission-window');

    Route::middleware('admin')->group(function () {
        Route::patch('/admin/repository/{capstoneId}/best', [RepositoryController::class, 'setBestStudy'])
            ->name('admin.repository.set-best');
        Route::get('/admin/repository/{capstoneId}/best-evidence/{fileIndex}', [RepositoryController::class, 'downloadBestEvidence'])
            ->whereNumber('fileIndex')
            ->name('admin.repository.best-evidence');
        Route::get('/admin/repository/{capstoneId}/best-evidence/{fileIndex}/preview', [RepositoryController::class, 'previewBestEvidence'])
            ->whereNumber('fileIndex')
            ->name('admin.repository.best-evidence.preview');
        Route::get('/admin/repository/{capstoneId}/edit', [RepositoryController::class, 'edit'])->name('admin.repository.edit');
        Route::put('/admin/repository/{capstoneId}', [RepositoryController::class, 'update'])->name('admin.repository.update');
        Route::delete('/admin/repository/{capstoneId}', [RepositoryController::class, 'destroy'])->name('admin.repository.destroy');
        Route::get('/admin/accounts', [AdminAccountController::class, 'index'])->name('admin.accounts.index');
        Route::get('/admin/accounts/instructor-template', [AdminAccountController::class, 'downloadInstructorTemplate'])->name('admin.accounts.template');
        Route::get('/admin/students', [AdminAccountController::class, 'students'])->name('admin.students.index');
        Route::get('/admin/student-masterlist', [StudentMasterlistController::class, 'index'])->name('admin.student-masterlist.index');
        Route::get('/admin/student-masterlist/template', [StudentMasterlistController::class, 'downloadTemplate'])->name('admin.student-masterlist.template');
        Route::post('/admin/student-masterlist', [StudentMasterlistController::class, 'upload'])->name('admin.student-masterlist.upload');
        Route::delete('/admin/student-masterlist', [StudentMasterlistController::class, 'destroySelected'])->name('admin.student-masterlist.destroy-selected');
        Route::delete('/admin/student-masterlist/{record}', [StudentMasterlistController::class, 'destroy'])->name('admin.student-masterlist.destroy');
        Route::post('/admin/accounts/import', [AdminAccountController::class, 'import'])->name('admin.accounts.import');
        Route::get('/admin/accounts/{user}/edit', [AdminAccountController::class, 'edit'])->name('admin.accounts.edit');
        Route::put('/admin/accounts/{user}', [AdminAccountController::class, 'update'])->name('admin.accounts.update');
        Route::patch('/admin/accounts/{user}/toggle-active', [AdminAccountController::class, 'toggleActive'])->name('admin.accounts.toggle-active');
        Route::delete('/admin/accounts/{user}', [AdminAccountController::class, 'destroy'])->name('admin.accounts.destroy');
    });

    /*
    |--------------------------------------------------------------------------
    | Announcement Management
    |--------------------------------------------------------------------------
    */

    /*
    |--------------------------------------------------------------------------
    | Announcement Management
    |--------------------------------------------------------------------------
    */

    Route::middleware('admin')->group(function () {

        Route::get('/admin/announcements',
            [AnnouncementController::class, 'index']
        )->name('admin.announcements.index');

        Route::get('/admin/announcements/create',
            [AnnouncementController::class, 'create']
        )->name('admin.announcements.create');

        Route::post('/admin/announcements',
            [AnnouncementController::class, 'store']
        )->name('admin.announcements.store');

        Route::get('/admin/announcements/{announcement}/edit',
            [AnnouncementController::class, 'edit']
        )->name('admin.announcements.edit');

        Route::put('/admin/announcements/{announcement}',
            [AnnouncementController::class, 'update']
        )->name('admin.announcements.update');

        Route::delete('/admin/announcements/{announcement}',
            [AnnouncementController::class, 'destroy']
        )->name('admin.announcements.destroy');

    });

    Route::middleware('instructor')->group(function () {
        Route::get('/instructor/student-submissions', [StudentCapstoneSubmissionController::class, 'instructorIndex'])
            ->name('instructor.student-submissions.index');
        Route::get('/instructor/student-submissions/{submission}', [StudentCapstoneSubmissionController::class, 'show'])
            ->name('instructor.student-submissions.show');
        Route::get('/instructor/student-submissions/{submission}/files/{file}/preview', [StudentCapstoneSubmissionController::class, 'preview'])
            ->name('instructor.student-submissions.preview');
        Route::post('/instructor/student-submissions/{submission}/file-access-requests', [StudentCapstoneSubmissionController::class, 'requestFileAccess'])
            ->name('instructor.student-submissions.file-access-requests.store');
    });
    Route::middleware('admin')->group(function () {
        Route::get('/admin/notifications', [AdminNotificationController::class, 'index'])
            ->name('admin.notifications.index');
        Route::patch('/admin/notifications/{notification}/read', [AdminNotificationController::class, 'markRead'])
            ->name('admin.notifications.read');
        Route::patch('/admin/notifications/read-all', [AdminNotificationController::class, 'markAllRead'])
            ->name('admin.notifications.read-all');

        Route::get('/admin/student-submissions', [StudentCapstoneSubmissionController::class, 'adminIndex'])
            ->name('admin.student-submissions.index');
        Route::get('/admin/student-submissions/{submission}', [StudentCapstoneSubmissionController::class, 'show'])
            ->name('admin.student-submissions.show');
        Route::get('/admin/student-submissions/{submission}/files/{file}/preview', [StudentCapstoneSubmissionController::class, 'preview'])
            ->name('admin.student-submissions.preview');
        Route::patch('/admin/student-submissions/{submission}/file-access-requests/{accessRequest}', [StudentCapstoneSubmissionController::class, 'decideFileAccessRequest'])
            ->name('admin.student-submissions.file-access-requests.update');
        Route::patch('/admin/student-submissions/{submission}/return', [StudentCapstoneSubmissionController::class, 'returnSubmission'])
            ->name('admin.student-submissions.return');
        Route::patch('/admin/student-submissions/{submission}/add-to-repository', [StudentCapstoneSubmissionController::class, 'addToRepository'])
            ->name('admin.student-submissions.add-to-repository');

    });

    /* Repository */
    Route::get('/repository', [RepositoryController::class, 'index'])->name('repository.index');
    Route::get('/repository/{capstoneId}', [RepositoryController::class, 'show'])->name('repository.show');
    Route::get('/instructor/repository', [RepositoryController::class, 'index'])->name('instructor.repository.index');
    Route::get('/instructor/repository/{capstoneId}', [RepositoryController::class, 'show'])->name('instructor.repository.show');

    /* Similarity Checker */
    Route::get('/similarity-checker', [SimilarityController::class, 'index'])->name('similarity.index');
    Route::post('/similarity-checker', [SimilarityController::class, 'check'])->name('similarity.check');

    /*
    |--------------------------------------------------------------------------
    | Legacy OCR Capstone Routes (Old Capstones)
    |--------------------------------------------------------------------------
    */
    Route::middleware('admin.ocr')->group(function () {
        Route::get('/admin/archived-capstones/create', [ArchivedCapstoneController::class, 'create'])->name('ocr.upload');
        Route::post('/admin/archived-capstones', [ArchivedCapstoneController::class, 'store'])->name('ocr.store');
    });
    Route::middleware('admin.ocr')->group(function () {
        Route::get('/admin/archived-capstones/{archivedCapstone}/review', [ArchivedCapstoneController::class, 'review'])->name('ocr.review');
        Route::put('/admin/archived-capstones/{archivedCapstone}', [ArchivedCapstoneController::class, 'update'])->name('ocr.update');
    });
    Route::middleware('admin')->group(function () {
        Route::patch('/admin/archived-capstones/{archivedCapstone}/approve', [ArchivedCapstoneController::class, 'approve'])->name('ocr.approve');
    });

});

require __DIR__.'/auth.php';

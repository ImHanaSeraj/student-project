
<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\StudentProfileController;
use App\Http\Controllers\Api\StudentProposalFileController;
use App\Http\Controllers\Api\ProposalController;
use App\Http\Controllers\Api\ProposalReviewController;
use App\Http\Controllers\Api\AcademicStaffController;
use App\Http\Controllers\Api\AcademicGroupController;
use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\IndustryLiaisonWorkspaceController;
use App\Http\Controllers\Api\InternalNotificationController;
use App\Http\Controllers\Api\ConversationController;

/*
|--------------------------------------------------------------------------
| Public Routes
|--------------------------------------------------------------------------
*/

Route::get('/status', function () {
    return response()->json([
        'success' => true,
        'message' => 'Student Project API is running.',
        'application' => 'Student Project',
        'version' => '1.0.0',
    ]);
});

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::post('/forgot-password', [AuthController::class, 'sendPasswordResetLink'])->middleware('throttle:5,1');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');
Route::get('/academic-groups', [AcademicGroupController::class, 'index']);
Route::get('/proposals/track/{trackingCode}', [ProposalController::class, 'track'])->middleware('throttle:10,1');

/*
|--------------------------------------------------------------------------
| Authenticated Routes
|--------------------------------------------------------------------------
*/

// Allow inactive accounts to explicitly revoke their current token.
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

Route::middleware(['auth:sanctum', 'active'])->group(function () {

    // Authentication
    Route::get('/user', [AuthController::class, 'user']);
    Route::get('/notifications', [InternalNotificationController::class, 'index']);
    Route::get('/conversations', [ConversationController::class, 'index']);
    Route::get('/conversations/{conversation}', [ConversationController::class, 'show']);
    Route::post('/notifications/{id}/read', [InternalNotificationController::class, 'markRead']);
    Route::put('/change-password', [AuthController::class, 'changePassword']);

    // Student Profile
    Route::get('/student-profile', [StudentProfileController::class, 'show']);
    Route::put('/student-profile', [StudentProfileController::class, 'update']);


    // Student Proposals
    Route::get('/proposals', [ProposalController::class, 'index']);
    Route::get('/proposals/{id}', [ProposalController::class, 'show']);
    Route::post('/proposals', [ProposalController::class, 'store']);
    Route::delete('/proposals/{id}', [ProposalController::class, 'destroy']);

    // Edit and resubmit a returned proposal
    Route::put('/proposals/{id}', [ProposalController::class, 'update']);
    Route::get('/proposals/{proposalId}/files', [StudentProposalFileController::class, 'metadata']);
    Route::post('/proposals/{proposalId}/files', [StudentProposalFileController::class, 'store']);
    Route::get('/proposals/{proposalId}/files/{fileId}/view', [StudentProposalFileController::class, 'view']);
    Route::get('/proposals/{proposalId}/files/{fileId}/download', [StudentProposalFileController::class, 'download']);

    // Available Supervisors for Students
    Route::get(
        '/available-supervisors',
        [AcademicStaffController::class, 'supervisorsForStudent']
    );

    /*
    |--------------------------------------------------------------------------
    | Supervisor Review
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:supervisor')->group(function () {

        Route::get(
            '/supervisor/proposals',
            [ProposalReviewController::class, 'supervisorIndex']
        );

        Route::post(
            '/proposals/{id}/supervisor-review',
            [ProposalReviewController::class, 'reviewBySupervisor']
        );
    });

    /*
    |--------------------------------------------------------------------------
    | Department Head Review
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:department_head')->group(function () {

        Route::get(
            '/department-head/proposals',
            [ProposalReviewController::class, 'departmentHeadIndex']
        );

        Route::post(
            '/proposals/{id}/department-review',
            [ProposalReviewController::class, 'reviewByDepartmentHead']
        );
    });

    /*
    |--------------------------------------------------------------------------
    | Industry Liaison
    |--------------------------------------------------------------------------
    */

    Route::middleware('role:industry_liaison')->group(function () {
        Route::post(
            '/industry-liaison/proposals/{proposalId}/tracking-events',
            [IndustryLiaisonWorkspaceController::class, 'recordEvent']
        );
        Route::get(
            '/industry-liaison/proposals/{proposalId}/files',
            [IndustryLiaisonWorkspaceController::class, 'files']
        );
        Route::get(
            '/industry-liaison/proposals/{proposalId}/files/archive',
            [IndustryLiaisonWorkspaceController::class, 'archive']
        );
        Route::get(
            '/industry-liaison/proposals/{proposalId}/files/{fileId}/download',
            [IndustryLiaisonWorkspaceController::class, 'download']
        );

        // Academic Groups
        Route::post(
            '/academic-groups',
            [AcademicGroupController::class, 'store']
        );

        Route::get(
            '/industry-liaison/academic-groups',
            [AcademicGroupController::class, 'managed']
        );

        Route::put(
            '/industry-liaison/academic-groups',
            [AcademicGroupController::class, 'updateManaged']
        );

        // Academic Staff Management
        Route::prefix('academic-staff')->group(function () {

            Route::get(
                '/approved-proposals',
                [AcademicStaffController::class, 'approvedProposals']
            );

            Route::get(
                '/',
                [AcademicStaffController::class, 'index']
            );

            Route::post(
                '/',
                [AcademicStaffController::class, 'store']
            );

            Route::put(
                '/{id}',
                [AcademicStaffController::class, 'update']
            );

            Route::patch(
                '/{id}/status',
                [AcademicStaffController::class, 'updateStatus']
            );
        });
    });

    /*
    |--------------------------------------------------------------------------
    | System Administration (management only; no academic approval endpoints)
    |--------------------------------------------------------------------------
    */
    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::get('/overview', [AdminDashboardController::class, 'overview']);
        Route::post('/reset/proposals', [AdminDashboardController::class, 'resetProposals']);
        Route::get('/users', [AdminDashboardController::class, 'users']);
        Route::post('/users', [AdminDashboardController::class, 'createUser']);
        Route::put('/users/{user}', [AdminDashboardController::class, 'updateUser']);
        Route::delete('/users/{user}', [AdminDashboardController::class, 'deleteUser']);
        Route::get('/groups', [AdminDashboardController::class, 'groups']);
        Route::post('/groups', [AdminDashboardController::class, 'createGroup']);
        Route::put('/groups/{group}', [AdminDashboardController::class, 'updateGroup']);
        Route::delete('/groups/{group}', [AdminDashboardController::class, 'deleteGroup']);
        Route::get('/proposals', [AdminDashboardController::class, 'proposals']);
        Route::get('/proposals/{proposal}', [AdminDashboardController::class, 'proposalDetails']);
        Route::get('/proposals/{proposal}/files/{fileId}/download', [AdminDashboardController::class, 'downloadProposalFile']);
        Route::get('/reports', [AdminDashboardController::class, 'reportOverview']);
        Route::get('/reports/export', [AdminDashboardController::class, 'exportReport']);
        Route::get('/settings', [AdminDashboardController::class, 'settings']);
        Route::put('/settings', [AdminDashboardController::class, 'updateSettings']);
        Route::get('/activity', [AdminDashboardController::class, 'activity']);
    });
});


<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\StudentProfileController;
use App\Http\Controllers\Api\ProposalController;
use App\Http\Controllers\Api\ProposalReviewController;
use App\Http\Controllers\Api\AcademicStaffController;
use App\Http\Controllers\Api\AcademicGroupController;
use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\IndustryLiaisonWorkspaceController;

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
Route::post('/login', [AuthController::class, 'login']);
Route::get('/academic-groups', [AcademicGroupController::class, 'index']);

/*
|--------------------------------------------------------------------------
| Authenticated Routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'active'])->group(function () {

    // Authentication
    Route::get('/user', [AuthController::class, 'user']);
    Route::post('/logout', [AuthController::class, 'logout']);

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
            '/industry-liaison/reset',
            [IndustryLiaisonWorkspaceController::class, 'reset']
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
        Route::get('/users', [AdminDashboardController::class, 'users']);
        Route::post('/users', [AdminDashboardController::class, 'createUser']);
        Route::put('/users/{user}', [AdminDashboardController::class, 'updateUser']);
        Route::get('/groups', [AdminDashboardController::class, 'groups']);
        Route::post('/groups', [AdminDashboardController::class, 'createGroup']);
        Route::put('/groups/{group}', [AdminDashboardController::class, 'updateGroup']);
        Route::get('/activity', [AdminDashboardController::class, 'activity']);
    });
});

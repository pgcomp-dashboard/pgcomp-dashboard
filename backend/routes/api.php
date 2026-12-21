<?php

use App\Http\Controllers\User\ProjectController as UserProjectController;
use App\Http\Controllers\Admin\ProjectDashboardController;
use App\Http\Controllers\Admin\ProjectController;
use App\Http\Controllers\Admin\AdminLattesController;
use App\Http\Controllers\Admin\AccreditationController;
use App\Http\Controllers\Admin\AdminApprovalController;
use App\Http\Controllers\Admin\ApprovalRequestController;
use App\Http\Controllers\Admin\AreaController;
use App\Http\Controllers\Admin\AwardCategoryController;
use App\Http\Controllers\Admin\AwardController;
use App\Http\Controllers\Admin\DefenseRequestController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\Admin\AwardDashboardController;
use App\Http\Controllers\Admin\AwardGrantingTypeController;
use App\Http\Controllers\Admin\AwardGrantorController;
use App\Http\Controllers\Admin\InternationalizationActionController;
use App\Http\Controllers\Admin\InternationalizationCategoryController;
use App\Http\Controllers\Admin\InternationalizationDashboardController;
use App\Http\Controllers\Admin\ConfigurationController;
use App\Http\Controllers\Admin\CourseController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ProfessorController;
use App\Http\Controllers\Admin\ProfessorProductionController;
use App\Http\Controllers\Admin\PublisherController;
use App\Http\Controllers\Admin\ScrapingExecutionController;
use App\Http\Controllers\Admin\SystemFunctionController;
use App\Http\Controllers\Admin\StratumQualisController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Admin\StudentRankingController;
use App\Http\Controllers\Admin\StudentProductionController;
use App\Http\Controllers\Admin\UserController as UserAdminController;
use App\Http\Controllers\User\AdminRequestController;
use App\Http\Controllers\User\AwardController as UserAwardController;
use App\Http\Controllers\User\DefenseRequestController as UserDefenseRequestController;
use App\Http\Controllers\User\DefenseRequestLookupController;
use App\Http\Controllers\User\ExternalMemberController;
use App\Http\Controllers\User\InternationalizationActionController as UserInternationalizationActionController;
use App\Http\Controllers\User\ProductionController;
use App\Http\Controllers\Admin\ProductionController as ProductionAdminController;
use App\Http\Controllers\User\LogoutController;
use App\Http\Controllers\User\UserController;
use App\Http\Controllers\User\UsersProductionsController;
use App\Http\Controllers\User\PublisherController as UserPublisherController;
use App\Http\Middleware\IsAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

// Healthcheck route
Route::get('healthcheck', function (Request $request) {
    DB::getPdo();
    $startTime = defined('LARAVEL_START') ? LARAVEL_START : $request->server('REQUEST_TIME_FLOAT');

    return ['success' => true, 'response_time_in_ms' => floor((microtime(true) - $startTime) * 1000)];
});

// Listagens públicas (sem login), somente leitura
Route::prefix('public')->middleware('throttle:60,1')->group(function () {
    Route::get('awards', [PublicController::class, 'awards']);
    Route::get('internationalization-actions', [PublicController::class, 'internationalization']);
});

// Public auth routes
Route::post('student-registration/request', [UserController::class, 'requestStudentRegistration']);
Route::post('student-registration/confirm', [UserController::class, 'confirmStudentRegistration']);
Route::get('student-registration/options', [UserController::class, 'studentRegistrationOptions']);
Route::post('student-registration', [UserController::class, 'registerStudent']);

// Middleware
Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    $user = $request->user()->load('secondaryEmail');
    return [
        ...$user->toArray(),
        'secondary_email' => $user->secondaryEmail?->email,
        'ano_ingresso' => $user->ano_ingresso,
        'ano_limite' => $user->ano_limite,
        'status_prazo' => $user->status_prazo?->value,
        'is_atrasado' => $user->is_atrasado,
    ];
});

// Sobrescreve o /api/logout do Fortify (ver LogoutController).
Route::middleware('auth:sanctum')->post('/logout', LogoutController::class)->name('api.logout');

// Logged group routes
Route::group(['middleware' => ['auth:sanctum']], function () {
    // Ações de internacionalização, disponíveis a qualquer usuário autenticado.
    Route::group(['as' => 'portal.', 'prefix' => 'portal'], function () {
        Route::get('internationalization-categories', [UserInternationalizationActionController::class, 'categories']);
        Route::get('internationalization-actions/{internationalization_action}/files/{slot}', [UserInternationalizationActionController::class, 'file']);
        // Atualização via POST: multipart não é lido em PUT.
        Route::post('internationalization-actions/{internationalization_action}', [UserInternationalizationActionController::class, 'update']);
        Route::apiResource('internationalization-actions', UserInternationalizationActionController::class)->only(['index', 'store', 'destroy']);
    });

    // Login general access routes
    Route::group(['as' => 'portal.', 'prefix' => 'portal', 'middleware' => ['approved']], function () {
        Route::get('journal', [PublisherController::class, 'journalByIssn']);
        Route::get('conference', [PublisherController::class, 'conferenceByInitials']);
        Route::apiResource('stratum_qualis', StratumQualisController::class)->only(['index']);
        Route::get('user', [UserController::class, 'userInfo']);
        Route::put('user', [UserController::class, 'updateUserInfo']);
        Route::put('user/password', [UserController::class, 'changePassword']);
        Route::post('lattes-update', [ProductionController::class, 'importLattesFile']);
        Route::get('system-functions/lattes-xml-upload', [SystemFunctionController::class, 'lattesXmlUploadStatus']);
        Route::get('productions', [ProductionController::class, 'userProductions']);
        Route::post('productions/{production}/featured', [UsersProductionsController::class, 'toggleFeatured']);
        Route::post('productions', [ProductionController::class, 'userCreateProduction']);
        Route::delete('productions/all', [ProductionController::class, 'deleteAll']);
        Route::apiResource('productions', ProductionController::class)->only(['update', 'destroy']);
        Route::post('productions/doi', [ProductionController::class, 'productionFromDoi']);
        Route::get('projects', [UserProjectController::class, 'index']);
        Route::post('admin-request', [AdminRequestController::class, 'store']);
        Route::get('admin-status', [AdminRequestController::class, 'getStatus']);
        Route::get('publishers', [PublisherController::class, 'index']);
        Route::post('publishers', [UserPublisherController::class, 'store']);

        // Prêmios do próprio usuário
        // Solicitação de banca (os 4 formulários de qualificação/defesa)
        Route::get('defense-request-forms', [UserDefenseRequestController::class, 'forms']);
        Route::get('board-register', [\App\Http\Controllers\Admin\BoardRegisterController::class, 'personal']);
        Route::get('defense-requests/lookup/students', [DefenseRequestLookupController::class, 'students']);
        Route::get('defense-requests/lookup/members', [DefenseRequestLookupController::class, 'members']);
        Route::post('defense-requests/external-members', [ExternalMemberController::class, 'store']);
        Route::apiResource('defense-requests', UserDefenseRequestController::class)->only(['index', 'show', 'store', 'update', 'destroy']);
        Route::post('defense-requests/{defense_request}/notify-list', [UserDefenseRequestController::class, 'notifyList']);
        Route::post('defense-requests/{defense_request}/restore', [UserDefenseRequestController::class, 'restore'])->withTrashed();
        Route::delete('defense-requests/{defense_request}/permanent', [UserDefenseRequestController::class, 'forceDestroy'])->withTrashed();
        Route::get('award-categories', [UserAwardController::class, 'categories']);
        Route::post('award-categories', [UserAwardController::class, 'storeCategory']);
        Route::get('award-granting-types', [UserAwardController::class, 'grantingTypes']);
        Route::get('award-grantors', [UserAwardController::class, 'grantors']);
        Route::post('award-grantors', [UserAwardController::class, 'storeGrantor']);
        Route::get('award-people', [UserAwardController::class, 'people']);
        Route::get('awards/{award}/attachment', [UserAwardController::class, 'attachment']);
        Route::post('awards/import', [UserAwardController::class, 'import']);
        Route::get('awards/claimable', [UserAwardController::class, 'claimable']);
        Route::get('awards/pending-count', [UserAwardController::class, 'pendingCount']);
        Route::post('awards/{award}/acknowledge-inclusion', [UserAwardController::class, 'acknowledgeInclusion']);
        Route::post('awards/{award}/winners/{winner}/claim', [UserAwardController::class, 'claim'])->scopeBindings();
        Route::post('awards/{award}/leave', [UserAwardController::class, 'leave']);
        Route::post('awards/{award}/discard', [UserAwardController::class, 'discard']);
        Route::get('awards/{award}/candidates', [UserAwardController::class, 'candidates']);
        Route::post('awards/{award}/candidates/{candidate}/include', [UserAwardController::class, 'includeInCandidate']);
        // Atualização via POST: multipart não é lido em PUT.
        Route::post('awards/{award}', [UserAwardController::class, 'update']);
        Route::apiResource('awards', UserAwardController::class)->only(['index', 'store', 'destroy']);

    });

    // Admin group routes
    Route::group(['as' => 'admin.', 'prefix' => 'admin', 'middleware' => [IsAdmin::class, 'approved']], function () {
        // Dashboard Routes
        Route::group(['name' => 'dashboard.', 'prefix' => 'dashboard'], function () {
            // TODO: Dar nomes melhores e mais padrao
            Route::get('program', [DashboardController::class, 'programName']);
            Route::get('all_production', [DashboardController::class, 'totalProductionsPerYear']);
            Route::get('students_production', [DashboardController::class, 'studentsProductions']);
            Route::get('production_per_qualis', [DashboardController::class, 'productionPerQualis']);
            Route::get('production-statistics', [DashboardController::class, 'productionStatistics']);
            Route::get('fields', [DashboardController::class, 'studentCountPerArea']);
            Route::get('students', [DashboardController::class, 'studentCountPerCourse']);
            Route::get('student-defense-statuses', [DashboardController::class, 'studentDefenseStatuses']);
            Route::get('total_students_per_advisor', [DashboardController::class, 'advisors']);
            Route::get('advisor/{professorId}/students', [DashboardController::class, 'advisorStudents']);
            Route::get('defenses_per_year', [DashboardController::class, 'defensesPerYear']);
            Route::get('enrollments_per_year', [DashboardController::class, 'enrollmentsPerYear']);
            Route::get('professors', [DashboardController::class, 'allProfessors']);
            Route::get('professor/{professorId}/productions', [DashboardController::class, 'professorProduction']);
            Route::get('pending-summary', [DashboardController::class, 'pendingSummary']);
        });

        Route::get('users/pending', [UserAdminController::class, 'indexPending']);
        Route::post('users/{user}/approve', [UserAdminController::class, 'approve']);
        Route::apiResource('users', UserAdminController::class);
        Route::post('publishers/{id}/approve', [PublisherController::class, 'approve']);
        Route::delete('publishers/pending', [PublisherController::class, 'destroyAllPending']);
        Route::apiResource('publishers', PublisherController::class);
        Route::apiResource('stratum_qualis', StratumQualisController::class)->parameters(['stratum_qualis' => 'qualis']);
        Route::apiResource('courses', CourseController::class)->except(['destroy']);
        Route::apiResource('areas', AreaController::class);

        // Prêmios
        Route::apiResource('award-categories', AwardCategoryController::class)->except(['show']);
        Route::apiResource('award-granting-types', AwardGrantingTypeController::class)->except(['show'])->parameters(['award-granting-types' => 'id']);
        Route::apiResource('award-grantors', AwardGrantorController::class)->except(['show'])->parameters(['award-grantors' => 'id']);
        Route::get('board-register', [\App\Http\Controllers\Admin\BoardRegisterController::class, 'index']);
        Route::get('board-register/{kind}/{stamp}', [\App\Http\Controllers\Admin\BoardRegisterController::class, 'show']);
        Route::put('board-register/{kind}/{stamp}', [\App\Http\Controllers\Admin\BoardRegisterController::class, 'update']);
        Route::get('defense-requests', [DefenseRequestController::class, 'index']);
        Route::get('defense-requests/lookup/students', [DefenseRequestLookupController::class, 'allStudents']);
        Route::put('defense-requests/history', [DefenseRequestController::class, 'moveHistorical']);
        Route::get('defense-requests/history', [DefenseRequestController::class, 'history']);
        Route::post('defense-requests', [UserDefenseRequestController::class, 'store']);
        Route::put('defense-requests/{defense_request}', [UserDefenseRequestController::class, 'update']);
        Route::post('defense-requests/{defense_request}/notify-list', [UserDefenseRequestController::class, 'notifyList']);
        Route::get('defense-requests/{defense_request}', [DefenseRequestController::class, 'show'])->withTrashed();
        Route::delete('defense-requests/{defense_request}', [DefenseRequestController::class, 'destroy']);
        Route::post('defense-requests/{defense_request}/restore', [DefenseRequestController::class, 'restore'])->withTrashed();
        Route::delete('defense-requests/{defense_request}/permanent', [DefenseRequestController::class, 'forceDestroy'])->withTrashed();
        Route::get('awards-dashboard', [AwardDashboardController::class, 'summary']);
        Route::get('awards/{award}/attachment', [AwardController::class, 'attachment']);
        Route::post('awards/{award}/discard', [AwardController::class, 'discard']);
        Route::get('awards/{award}/candidates', [AwardController::class, 'candidates']);
        Route::post('awards/{award}/candidates/{candidate}/include', [AwardController::class, 'includeInCandidate']);
        // Atualização via POST: multipart não é lido em PUT.
        Route::post('awards/{award}', [AwardController::class, 'update']);
        Route::apiResource('awards', AwardController::class)->only(['index', 'show', 'destroy']);

        // Internacionalização
        Route::apiResource('internationalization-categories', InternationalizationCategoryController::class)->except(['show']);
        Route::get('internationalization-dashboard', [InternationalizationDashboardController::class, 'summary']);
        Route::post('internationalization-actions', [UserInternationalizationActionController::class, 'store']);
        Route::get('internationalization-actions/{internationalization_action}/files/{slot}', [InternationalizationActionController::class, 'file']);
        // Atualização via POST: multipart não é lido em PUT.
        Route::post('internationalization-actions/{internationalization_action}', [InternationalizationActionController::class, 'update']);
        Route::apiResource('internationalization-actions', InternationalizationActionController::class)->only(['index', 'show', 'destroy']);

        Route::apiResource('students', StudentController::class);
        Route::get('student-ranking', [StudentRankingController::class, 'index']);
        Route::apiResource('students.productions', StudentProductionController::class);
        Route::apiResource('professors', ProfessorController::class);
        Route::get('productions/featured', [UsersProductionsController::class, 'getFeatured']);
        Route::apiResource('professors.productions', ProfessorProductionController::class);
        Route::post('professors/{professors}/productions/doi', [ProfessorProductionController::class, 'storeFromDoi']);
        Route::delete('professors/{professors}/productions-all', [ProfessorProductionController::class, 'destroyAll']);

        Route::apiResource('professors.projects', ProjectController::class);
        Route::delete('professors/{professor}/projects-all', [ProjectController::class, 'destroyAll']);
        Route::post('professors/{professor}/projects/import-lattes', [ProjectController::class, 'importLattesFile']);

        Route::prefix('projects-dashboard')->group(function () {
            Route::get('summary', [ProjectDashboardController::class, 'summary']);
            Route::get('table', [ProjectDashboardController::class, 'table']);
            Route::get('professors', [ProjectDashboardController::class, 'professors']);
        });

        Route::apiResource('professors.projects', ProjectController::class);
        Route::delete('professors/{professor}/projects-all', [ProjectController::class, 'destroyAll']);
        Route::post('professors/{professor}/projects/import-lattes', [ProjectController::class, 'importLattesFile']);

        Route::prefix('projects-dashboard')->group(function () {
            Route::get('summary', [ProjectDashboardController::class, 'summary']);
            Route::get('table', [ProjectDashboardController::class, 'table']);
            Route::get('professors', [ProjectDashboardController::class, 'professors']);
        });

        Route::get('accreditation/resolution-link', [AccreditationController::class, 'getResolutionLink']);
        Route::apiResource('accreditation', AccreditationController::class)->except(['destroy']);

        Route::get('approval-requests', [ApprovalRequestController::class, 'index']);
        Route::post('approval-requests/approve-many', [ApprovalRequestController::class, 'approveMany']);
        Route::post('approval-requests/{id}/approve', [ApprovalRequestController::class, 'approve']);
        Route::post('approval-requests/{id}/reject', [ApprovalRequestController::class, 'reject']);

        Route::get('admin-request', [AdminApprovalController::class, 'index']);
        Route::post('admin-request/{user}', [AdminApprovalController::class, 'update'])->middleware('can:approve,user');

        Route::apiResource('configurations', ConfigurationController::class);
        Route::get('system-functions', [SystemFunctionController::class, 'index']);
        Route::put('system-functions/lattes-xml-upload', [SystemFunctionController::class, 'updateLattesXmlUpload']);
        Route::post('lattes-update/{user}', [ProductionAdminController::class, 'importLattesFile']);

        Route::group(['middleware' => ['is_manager']], function () {
            Route::get('lattes-uploads', [AdminLattesController::class, 'index']);
            Route::get('lattes-uploads/{user}/download', [AdminLattesController::class, 'download']);
        });


        //Update Qualis By SpreadSheets
        Route::post('publishers/import', [PublisherController::class, 'import']);

        // Scraping routes
        Route::get('scraping_execution', [ScrapingExecutionController::class, 'listExecutions']);
        Route::get('scraping_execution_interval', [ScrapingExecutionController::class, 'getInterval']);
        Route::post('scraping_execution_interval', [ScrapingExecutionController::class, 'setInterval']);
        Route::post('execute_scraping', [ScrapingExecutionController::class, 'execute']);
        Route::post('execute_professor_scraping', [ScrapingExecutionController::class, 'professor_scraping']);
    });
});

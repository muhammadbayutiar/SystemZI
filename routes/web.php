<?php

use App\Http\Controllers\Admin\AdministrationController;
use App\Http\Controllers\Admin\AccountManagementController;
use App\Http\Controllers\Admin\OrganizationStructureController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EvaluationController;
use App\Http\Controllers\EvaluationExportController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TppEvaluationController;
use App\Http\Controllers\TppResultsController;
use App\Http\Controllers\UnitWorksheetController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : redirect()->route('login');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::get('/profile/photo', [ProfileController::class, 'photo'])->name('profile.photo');
    Route::post('/profile/photo', [ProfileController::class, 'updatePhoto'])->name('profile.photo.update');
    Route::delete('/profile/photo', [ProfileController::class, 'deletePhoto'])->name('profile.photo.delete');
    Route::get('/evaluations/{evaluation}/export', EvaluationExportController::class)->name('evaluations.export');

    Route::middleware('role:admin_system')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [AdministrationController::class, 'index'])->name('index');
        Route::get('/organization-structure', [OrganizationStructureController::class, 'index'])->name('structure.index');
        Route::post('/organization-structure/units', [OrganizationStructureController::class, 'storeUnit'])->name('structure.units.store');
        Route::patch('/organization-structure/units/{unit}', [OrganizationStructureController::class, 'updateUnit'])->name('structure.units.update');
        Route::delete('/organization-structure/units/{unit}', [OrganizationStructureController::class, 'destroyUnit'])->name('structure.units.destroy');
        Route::post('/organization-structure/groups', [OrganizationStructureController::class, 'storeGroup'])->name('structure.groups.store');
        Route::patch('/organization-structure/groups/{group}', [OrganizationStructureController::class, 'updateGroup'])->name('structure.groups.update');
        Route::delete('/organization-structure/groups/{group}', [OrganizationStructureController::class, 'destroyGroup'])->name('structure.groups.destroy');
        Route::get('/accounts', [AccountManagementController::class, 'index'])->name('accounts.index');
        Route::get('/accounts/{user}/photo', [AccountManagementController::class, 'photo'])->name('accounts.photo');
        Route::patch('/accounts/{user}', [AccountManagementController::class, 'update'])->name('accounts.update');
        Route::put('/accounts/{user}/password', [AccountManagementController::class, 'updatePassword'])->name('accounts.password');
        Route::delete('/accounts/{user}', [AccountManagementController::class, 'destroy'])->name('accounts.destroy');
        Route::post('/users', [AdministrationController::class, 'storeUser'])->name('users.store');
        Route::post('/cycles', [AdministrationController::class, 'storeCycle'])->name('cycles.store');
        Route::post('/cycles/from-existing', [AdministrationController::class, 'storeCycleFromExisting'])->name('cycles.from-existing');
        Route::patch('/cycles/{cycle}', [AdministrationController::class, 'updateCycle'])->name('cycles.update');
        Route::delete('/cycles/{cycle}', [AdministrationController::class, 'destroyCycle'])->name('cycles.destroy');
        Route::put('/cycles/{cycle}/weights', [AdministrationController::class, 'updateWeights'])->name('cycles.weights');
        Route::post('/assignments', [AdministrationController::class, 'assignEvaluator'])->name('assignments.store');
        Route::patch('/assignments/{assignment}', [AdministrationController::class, 'updateAssignment'])->name('assignments.update');
        Route::delete('/assignments/{assignment}', [AdministrationController::class, 'destroyAssignment'])->name('assignments.destroy');
    });

    Route::middleware('role:unit_admin')->group(function () {
        Route::get('/unit/worksheets', UnitWorksheetController::class)->name('unit.worksheets.index');
        Route::get('/unit/worksheets/{evaluation}/dashboard', [UnitWorksheetController::class, 'dashboard'])->name('unit.worksheets.dashboard');
        Route::get('/evaluations/{evaluation}/unit', [EvaluationController::class, 'unitSheet'])->name('evaluations.unit');
        Route::post('/evaluations/{evaluation}/unit/autosave', [EvaluationController::class, 'autosaveUnit'])->name('evaluations.unit.autosave');
        Route::post('/evaluations/{evaluation}/unit/preview-scores', [EvaluationController::class, 'previewUnitScores'])->name('evaluations.unit.preview-scores');
        Route::put('/evaluations/{evaluation}/unit', [EvaluationController::class, 'saveUnit'])->name('evaluations.unit.save');
        Route::post('/evaluations/{evaluation}/unit/submit', [EvaluationController::class, 'submitUnit'])->name('evaluations.unit.submit');
    });

    Route::middleware('role:tpp')->group(function () {
        Route::get('/tpp/results', [TppResultsController::class, 'index'])->name('tpp.results.index');
        Route::get('/tpp/results/{evaluation}', [TppResultsController::class, 'show'])->name('tpp.results.show');
        Route::get('/tpp/evaluations', TppEvaluationController::class)->name('tpp.evaluations.index');
        Route::get('/tpp/evaluations/{evaluation}/dashboard', [TppEvaluationController::class, 'dashboard'])->name('tpp.evaluations.dashboard');
        Route::get('/evaluations/{evaluation}/tpp', [EvaluationController::class, 'tppSheet'])->name('evaluations.tpp');
        Route::post('/evaluations/{evaluation}/tpp/autosave', [EvaluationController::class, 'autosaveTpp'])->name('evaluations.tpp.autosave');
        Route::post('/evaluations/{evaluation}/tpp/preview-scores', [EvaluationController::class, 'previewTppScores'])->name('evaluations.tpp.preview-scores');
        Route::put('/evaluations/{evaluation}/tpp', [EvaluationController::class, 'saveTpp'])->name('evaluations.tpp.save');
        Route::post('/evaluations/{evaluation}/tpp/submit', [EvaluationController::class, 'submitTpp'])->name('evaluations.tpp.submit');
    });
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

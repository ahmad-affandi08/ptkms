<?php

use App\Domain\Hr\Http\Controllers\AnnouncementController;
use App\Domain\Hr\Http\Controllers\AttendanceController;
use App\Domain\Hr\Http\Controllers\AttendanceCorrectionController;
use App\Domain\Hr\Http\Controllers\AttendanceRecapController;
use App\Domain\Hr\Http\Controllers\BusinessTripController;
use App\Domain\Hr\Http\Controllers\BusinessTripSettlementController;
use App\Domain\Hr\Http\Controllers\ContractController;
use App\Domain\Hr\Http\Controllers\DepartmentController;
use App\Domain\Hr\Http\Controllers\EmployeeController;
use App\Domain\Hr\Http\Controllers\EmployeeLoanController;
use App\Domain\Hr\Http\Controllers\ExpenseClaimController;
use App\Domain\Hr\Http\Controllers\HolidayController;
use App\Domain\Hr\Http\Controllers\HrSettingsController;
use App\Domain\Hr\Http\Controllers\LeaveBalanceController;
use App\Domain\Hr\Http\Controllers\LeaveRequestController;
use App\Domain\Hr\Http\Controllers\LeaveTypeController;
use App\Domain\Hr\Http\Controllers\MyAttendanceController;
use App\Domain\Hr\Http\Controllers\OnboardingController;
use App\Domain\Hr\Http\Controllers\OvertimeRequestController;
use App\Domain\Hr\Http\Controllers\RecruitmentController;
use App\Domain\Hr\Http\Controllers\ReviewCycleController;
use App\Domain\Hr\Http\Controllers\ShiftRosterController;
use App\Domain\Hr\Http\Controllers\TripSettingsController;
use App\Domain\Hr\Http\Controllers\WorkLocationController;
use App\Domain\Hr\Http\Controllers\WorkScheduleController;
use App\Domain\Hr\Http\Middleware\EnsureHrAccess;
use Illuminate\Support\Facades\Route;

// Layanan mandiri: karyawan aktif, atau pemegang salah satu izin yang disebut.
$staff = fn (string ...$permissions): string => EnsureHrAccess::class.($permissions ? ':'.implode(',', $permissions) : '');

// Karyawan
Route::middleware('can:karyawan.kelola')->group(function () {
    Route::get('employees/create', [EmployeeController::class, 'create'])->name('employees.create');
    Route::post('employees', [EmployeeController::class, 'store'])->name('employees.store');
    Route::get('employees/{employee}/edit', [EmployeeController::class, 'edit'])->name('employees.edit');
    Route::put('employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
    Route::post('employees/{employee}/account', [EmployeeController::class, 'account'])->name('employees.account');
    Route::post('employees/{employee}/offboard', [EmployeeController::class, 'offboard'])->name('employees.offboard');
    Route::delete('employees/{employee}/documents/{document}', [EmployeeController::class, 'destroyDocument'])->name('employees.documents.destroy');
    Route::post('employees/{employee}/contracts', [ContractController::class, 'store'])->name('employees.contracts.store');
    Route::put('contracts/{contract}', [ContractController::class, 'update'])->name('contracts.update');
    Route::delete('contracts/{contract}', [ContractController::class, 'destroy'])->name('contracts.destroy');
});
Route::middleware('can_any:karyawan.lihat,karyawan.kelola')->group(function () {
    Route::get('employees', [EmployeeController::class, 'index'])->name('employees.index');
    Route::get('employees/{employee}', [EmployeeController::class, 'show'])->name('employees.show');
    Route::get('employees/{employee}/photo', [EmployeeController::class, 'photo'])->name('employees.photo');
});
// Berkas karyawan (KTP, NPWP, kontrak, dst.) sama sensitifnya dengan NIK dan NPWP: izin yang sama.
Route::middleware('can:karyawan.data-sensitif')->get('employees/{employee}/documents/{document}', [EmployeeController::class, 'document'])->name('employees.documents.show');

// Absensi
Route::middleware($staff())->group(function () {
    Route::get('my-attendance', [MyAttendanceController::class, 'index'])->name('my-attendance.index');
    Route::post('my-attendance/clock-in', [MyAttendanceController::class, 'clockIn'])->name('my-attendance.clock-in');
    Route::post('my-attendance/clock-out', [MyAttendanceController::class, 'clockOut'])->name('my-attendance.clock-out');
});
Route::middleware($staff('absensi.kelola', 'absensi.lihat-tim'))->group(function () {
    Route::get('attendances', [AttendanceController::class, 'index'])->name('attendances.index');
    Route::get('attendances/{attendance}', [AttendanceController::class, 'show'])->name('attendances.show');
    Route::get('attendances/{attendance}/photo/{collection}', [AttendanceController::class, 'photo'])->name('attendances.photo');

    Route::get('attendance-corrections', [AttendanceCorrectionController::class, 'index'])->name('attendance-corrections.index');
    Route::get('attendance-corrections/create', [AttendanceCorrectionController::class, 'create'])->name('attendance-corrections.create');
    Route::post('attendance-corrections', [AttendanceCorrectionController::class, 'store'])->name('attendance-corrections.store');
    Route::post('attendance-corrections/{attendance_correction}/approve', [AttendanceCorrectionController::class, 'approve'])->middleware('can_any:absensi.kelola,absensi.lihat-tim')->name('attendance-corrections.approve');
    Route::post('attendance-corrections/{attendance_correction}/reject', [AttendanceCorrectionController::class, 'reject'])->middleware('can_any:absensi.kelola,absensi.lihat-tim')->name('attendance-corrections.reject');
    Route::post('attendance-corrections/{attendance_correction}/cancel', [AttendanceCorrectionController::class, 'cancel'])->name('attendance-corrections.cancel');
});
Route::middleware('can_any:absensi.kelola,absensi.lihat-tim')->group(function () {
    Route::get('attendance-recap', [AttendanceRecapController::class, 'index'])->name('attendance-recap.index');
    Route::get('attendance-recap/export', [AttendanceRecapController::class, 'export'])->name('attendance-recap.export');
});

// Cuti
Route::middleware($staff('cuti.kelola', 'cuti.setujui-tim'))->group(function () {
    Route::get('leave-requests', [LeaveRequestController::class, 'index'])->name('leave-requests.index');
    Route::get('leave-requests/create', [LeaveRequestController::class, 'create'])->name('leave-requests.create');
    Route::post('leave-requests', [LeaveRequestController::class, 'store'])->name('leave-requests.store');
    Route::get('leave-requests/{leave_request}', [LeaveRequestController::class, 'show'])->name('leave-requests.show');
    Route::get('leave-requests/{leave_request}/attachments/{attachment}', [LeaveRequestController::class, 'attachment'])->name('leave-requests.attachments.show');
    Route::post('leave-requests/{leave_request}/approve', [LeaveRequestController::class, 'approve'])->middleware('can_any:cuti.kelola,cuti.setujui-tim')->name('leave-requests.approve');
    Route::post('leave-requests/{leave_request}/reject', [LeaveRequestController::class, 'reject'])->middleware('can_any:cuti.kelola,cuti.setujui-tim')->name('leave-requests.reject');
    Route::post('leave-requests/{leave_request}/cancel', [LeaveRequestController::class, 'cancel'])->name('leave-requests.cancel');
});
Route::middleware($staff('cuti.kelola'))->get('leave-balances', [LeaveBalanceController::class, 'index'])->name('leave-balances.index');
Route::middleware('can:cuti.kelola')->post('leave-balances', [LeaveBalanceController::class, 'adjust'])->name('leave-balances.adjust');

// Lembur
Route::middleware($staff('lembur.kelola', 'lembur.setujui-tim'))->group(function () {
    Route::get('overtime-requests', [OvertimeRequestController::class, 'index'])->name('overtime-requests.index');
    Route::get('overtime-requests/create', [OvertimeRequestController::class, 'create'])->name('overtime-requests.create');
    Route::post('overtime-requests', [OvertimeRequestController::class, 'store'])->name('overtime-requests.store');
    Route::post('overtime-requests/{overtime_request}/approve', [OvertimeRequestController::class, 'approve'])->middleware('can_any:lembur.kelola,lembur.setujui-tim')->name('overtime-requests.approve');
    Route::post('overtime-requests/{overtime_request}/reject', [OvertimeRequestController::class, 'reject'])->middleware('can_any:lembur.kelola,lembur.setujui-tim')->name('overtime-requests.reject');
    Route::post('overtime-requests/{overtime_request}/cancel', [OvertimeRequestController::class, 'cancel'])->name('overtime-requests.cancel');
});

// Klaim biaya: karyawan aktif melihat miliknya; atasan, SDM, dan Keuangan melihat yang relevan (dibatasi visibleTo). Pengajuan lewat aplikasi mobile.
Route::middleware($staff('klaim.kelola', 'klaim.setujui-tim', 'klaim.cairkan'))->group(function () {
    Route::get('expense-claims', [ExpenseClaimController::class, 'index'])->name('expense-claims.index');
    Route::get('expense-claims/{expense_claim}/receipts/{media}', [ExpenseClaimController::class, 'receipt'])->whereNumber('media')->name('expense-claims.receipts.show');
    Route::post('expense-claims/{expense_claim}/approve', [ExpenseClaimController::class, 'approve'])->middleware('can_any:klaim.kelola,klaim.setujui-tim')->name('expense-claims.approve');
    Route::post('expense-claims/{expense_claim}/reject', [ExpenseClaimController::class, 'reject'])->middleware('can_any:klaim.kelola,klaim.setujui-tim')->name('expense-claims.reject');
    Route::post('expense-claims/{expense_claim}/cancel', [ExpenseClaimController::class, 'cancel'])->name('expense-claims.cancel');
    Route::post('expense-claims/{expense_claim}/voucher', [ExpenseClaimController::class, 'voucher'])->middleware('can:klaim.cairkan')->name('expense-claims.voucher');
});

// Pinjaman karyawan: sama seperti klaim; pengajuan lewat aplikasi mobile.
Route::middleware($staff('pinjaman.kelola', 'pinjaman.setujui-tim', 'pinjaman.cairkan'))->group(function () {
    Route::get('employee-loans', [EmployeeLoanController::class, 'index'])->name('employee-loans.index');
    Route::post('employee-loans/{employee_loan}/approve', [EmployeeLoanController::class, 'approve'])->middleware('can_any:pinjaman.kelola,pinjaman.setujui-tim')->name('employee-loans.approve');
    Route::post('employee-loans/{employee_loan}/reject', [EmployeeLoanController::class, 'reject'])->middleware('can_any:pinjaman.kelola,pinjaman.setujui-tim')->name('employee-loans.reject');
    Route::post('employee-loans/{employee_loan}/cancel', [EmployeeLoanController::class, 'cancel'])->name('employee-loans.cancel');
    Route::post('employee-loans/{employee_loan}/postpone', [EmployeeLoanController::class, 'postpone'])->middleware('can:pinjaman.kelola')->name('employee-loans.postpone');
    Route::post('employee-loans/{employee_loan}/voucher', [EmployeeLoanController::class, 'voucher'])->middleware('can:pinjaman.cairkan')->name('employee-loans.voucher');
});

// Jadwal shift mingguan: hanya pengelola absensi.
Route::middleware('can:absensi.kelola')->group(function () {
    Route::get('shift-roster', [ShiftRosterController::class, 'index'])->name('shift-roster.index');
    Route::put('shift-roster', [ShiftRosterController::class, 'update'])->name('shift-roster.update');
});

// Rekrutmen dan onboarding: pengelola rekrutmen.
Route::middleware('can:rekrutmen.kelola')->group(function () {
    Route::get('recruitment', [RecruitmentController::class, 'index'])->name('recruitment.index');
    Route::post('recruitment', [RecruitmentController::class, 'store'])->name('recruitment.store');
    Route::put('recruitment/{job_opening}', [RecruitmentController::class, 'update'])->name('recruitment.update');
    Route::post('recruitment/{job_opening}/toggle', [RecruitmentController::class, 'toggle'])->name('recruitment.toggle');
    Route::get('recruitment/{job_opening}/candidates', [RecruitmentController::class, 'candidates'])->name('recruitment.candidates.index');
    Route::post('recruitment/{job_opening}/candidates', [RecruitmentController::class, 'storeCandidate'])->name('recruitment.candidates.store');
    Route::post('candidates/{candidate}/advance', [RecruitmentController::class, 'advance'])->name('recruitment.candidates.advance');
    Route::post('candidates/{candidate}/reject', [RecruitmentController::class, 'reject'])->name('recruitment.candidates.reject');
    Route::post('candidates/{candidate}/hire', [RecruitmentController::class, 'hire'])->name('recruitment.candidates.hire');
    Route::get('onboarding', [OnboardingController::class, 'index'])->name('onboarding.index');
    Route::post('onboarding/{onboarding_task}/toggle', [OnboardingController::class, 'toggle'])->name('onboarding.toggle');
});

// Penilaian kinerja: siklus dikelola SDM; atasan dan karyawan memakai aplikasi mobile.
Route::middleware('can:kinerja.kelola')->group(function () {
    Route::get('performance-cycles', [ReviewCycleController::class, 'index'])->name('performance-cycles.index');
    Route::post('performance-cycles', [ReviewCycleController::class, 'store'])->name('performance-cycles.store');
    Route::get('performance-cycles/{performance_cycle}', [ReviewCycleController::class, 'show'])->name('performance-cycles.show');
    Route::post('performance-cycles/{performance_cycle}/close', [ReviewCycleController::class, 'close'])->name('performance-cycles.close');
});

// Pengumuman: ditulis pemegang pengumuman.kelola; dibaca semua pengguna di aplikasi mobile.
Route::middleware('can:pengumuman.kelola')->resource('announcements', AnnouncementController::class)->only(['index', 'store', 'update', 'destroy']);

// Perjalanan dinas: karyawan aktif mengajukan sendiri; atasan yang ditunjuk dan pemegang izin melihat yang relevan (dibatasi visibleTo).
Route::middleware($staff('perjalanan.lihat-semua', 'perjalanan.setujui'))->group(function () {
    Route::get('business-trips', [BusinessTripController::class, 'index'])->name('business-trips.index');
    Route::get('business-trips/create', [BusinessTripController::class, 'create'])->name('business-trips.create');
    Route::post('business-trips', [BusinessTripController::class, 'store'])->name('business-trips.store');
    Route::get('business-trips/{business_trip}', [BusinessTripController::class, 'show'])->name('business-trips.show');
    Route::get('business-trips/{business_trip}/edit', [BusinessTripController::class, 'edit'])->name('business-trips.edit');
    Route::put('business-trips/{business_trip}', [BusinessTripController::class, 'update'])->name('business-trips.update');
    Route::get('business-trips/{business_trip}/pdf', [BusinessTripController::class, 'pdf'])->middleware('throttle:20,1')->name('business-trips.pdf');
    Route::post('business-trips/{business_trip}/submit', [BusinessTripController::class, 'submit'])->name('business-trips.submit');
    Route::post('business-trips/{business_trip}/approve', [BusinessTripController::class, 'approve'])->middleware('can:perjalanan.setujui')->name('business-trips.approve');
    Route::post('business-trips/{business_trip}/reject', [BusinessTripController::class, 'reject'])->middleware('can:perjalanan.setujui')->name('business-trips.reject');
    Route::post('business-trips/{business_trip}/cancel', [BusinessTripController::class, 'cancel'])->name('business-trips.cancel');
    Route::post('business-trips/{business_trip}/voucher', [BusinessTripController::class, 'voucher'])->middleware('can:perjalanan.cairkan')->name('business-trips.voucher');
    // Pertanggungjawaban setelah pulang
    Route::get('business-trips/{business_trip}/settlement', [BusinessTripSettlementController::class, 'edit'])->name('business-trips.settlement.edit');
    Route::put('business-trips/{business_trip}/settlement', [BusinessTripSettlementController::class, 'update'])->name('business-trips.settlement.update');
    Route::post('business-trips/{business_trip}/receipts', [BusinessTripSettlementController::class, 'storeReceipts'])->name('business-trips.receipts.store');
    Route::get('business-trips/{business_trip}/receipts/{media}', [BusinessTripSettlementController::class, 'receipt'])->whereNumber('media')->name('business-trips.receipts.show');
    Route::delete('business-trips/{business_trip}/receipts/{media}', [BusinessTripSettlementController::class, 'destroyReceipt'])->whereNumber('media')->name('business-trips.receipts.destroy');
    Route::post('business-trips/{business_trip}/settlement/approve', [BusinessTripSettlementController::class, 'approve'])->middleware('can:perjalanan.cairkan')->name('business-trips.settlement.approve');
    Route::post('business-trips/{business_trip}/settlement/reject', [BusinessTripSettlementController::class, 'reject'])->middleware('can:perjalanan.cairkan')->name('business-trips.settlement.reject');
    Route::post('business-trips/{business_trip}/settlement/voucher', [BusinessTripSettlementController::class, 'voucher'])->middleware('can:perjalanan.cairkan')->name('business-trips.settlement.voucher');
});

// Pengaturan SDM
Route::middleware('can:sdm.pengaturan')->group(function () {
    Route::resource('departments', DepartmentController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('work-locations', WorkLocationController::class)->only(['index', 'store', 'update', 'destroy'])->parameters(['work-locations' => 'work_location']);
    Route::resource('work-schedules', WorkScheduleController::class)->only(['index', 'store', 'update', 'destroy'])->parameters(['work-schedules' => 'work_schedule']);
    Route::resource('holidays', HolidayController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::post('holidays/paste', [HolidayController::class, 'paste'])->name('holidays.paste');
    Route::post('holidays/fixed', [HolidayController::class, 'fixed'])->name('holidays.fixed');
    Route::post('holidays/{holiday}/deduct', [HolidayController::class, 'deduct'])->middleware('can:cuti.kelola')->name('holidays.deduct');
    Route::resource('leave-types', LeaveTypeController::class)->only(['index', 'store', 'update', 'destroy'])->parameters(['leave-types' => 'leave_type']);
    Route::get('trip-settings', [TripSettingsController::class, 'edit'])->name('trip-settings.edit');
    Route::put('trip-settings', [TripSettingsController::class, 'update'])->name('trip-settings.update');
    Route::get('hr-settings', [HrSettingsController::class, 'edit'])->name('settings.edit');
    Route::put('hr-settings', [HrSettingsController::class, 'update'])->name('settings.update');
});

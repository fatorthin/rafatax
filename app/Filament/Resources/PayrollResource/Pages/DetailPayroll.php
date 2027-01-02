<?php

namespace App\Filament\Resources\PayrollResource\Pages;

use App\Filament\Resources\PayrollResource;
use App\Jobs\SendPayslipPdf;
use App\Models\Payroll;
use App\Models\PayrollDetail;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\StaffCompetency;
use Carbon\Carbon;
use Filament\Actions;
use Filament\Forms\Components\Fieldset;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\ActionsPosition;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

class DetailPayroll extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = PayrollResource::class;

    protected static string $view = 'filament.resources.payroll-resource.pages.detail-payroll';

    public Payroll $record;

    public function getTitle(): string
    {
        return 'Detail Payroll - ' . $this->record->name;
    }

    /**
     * Hitung total gaji dengan semua komponen
     */
    public static function computeTotalSalary($data)
    {
        // Handle both array dan Get object dari Filament
        $getValue = function ($key) use ($data) {
            if (is_array($data)) {
                return $data[$key] ?? 0;
            }

            // Untuk Get object, gunakan callable
            return $data($key) ?? 0;
        };

        $salary = (int) $getValue('salary');
        $bonusPosition = (int) $getValue('bonus_position');
        $bonusCompetency = (int) $getValue('bonus_competency');
        $overtimeCount = (float) $getValue('overtime_count');
        $visitSoloCount = (int) $getValue('visit_solo_count');
        $visitLuarSoloCount = (int) $getValue('visit_luar_solo_count');
        $sickLeaveCount = (int) $getValue('sick_leave_count');
        $halfdayCount = (int) $getValue('halfday_count');
        $leaveCount = (int) $getValue('leave_count');
        $bonusLain = (int) $getValue('bonus_lain');
        $cutBpjsKesehatan = (int) $getValue('cut_bpjs_kesehatan');
        $cutBpjsKetenagakerjaan = (int) $getValue('cut_bpjs_ketenagakerjaan');
        $cutLain = (int) $getValue('cut_lain');
        $cutHutang = (int) $getValue('cut_hutang');

        // Hitung bonus
        $overtimeMultiplier = (int) $getValue('overtime_multiplier');
        $bonusLembur = $overtimeCount * $overtimeMultiplier;
        $bonusVisitSolo = $visitSoloCount * 10000;
        $bonusVisitLuar = $visitLuarSoloCount * 15000;
        $bonusTransport = (int) $getValue('bonus_transport');
        $bonusPulsa = (int) $getValue('bonus_pulsa');

        // Hitung potongan
        $cutSakit = $sickLeaveCount * 0.5 * $salary / 25;
        $cutHalfday = $halfdayCount * 0.5 * $salary / 25;
        $cutIjin = $leaveCount * $salary / 25;

        // Total
        $total = $salary + $bonusPosition + $bonusCompetency + $bonusTransport + $bonusPulsa + $bonusLembur + $bonusVisitSolo + $bonusVisitLuar + $bonusLain - $cutBpjsKesehatan - $cutBpjsKetenagakerjaan - $cutLain - $cutHutang - $cutSakit - $cutHalfday - $cutIjin;

        return $total;
    }

    /**
     * Format nilai ke currency
     */
    public static function formatCurrency($value)
    {
        return 'Rp ' . number_format((int) $value, 0, ',', '.');
    }

    /**
     * Atribut agar kolom tetap terlihat saat tabel discroll horizontal
     */
    private static function stickyColumn(int $left, int $width, bool $isLast = false): array
    {
        return [
            'class' => 'payroll-sticky' . ($isLast ? ' payroll-sticky-last' : ''),
            'style' => "left: {$left}px; width: {$width}px; min-width: {$width}px; max-width: {$width}px;",
        ];
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->record($this->record)
            ->schema([
                Section::make('Informasi Payroll')
                    ->schema([
                        TextEntry::make('name')->label('Nama'),
                        TextEntry::make('payroll_date')->label('Periode')->date('F Y'),
                        TextEntry::make('created_at')->label('Dibuat')->dateTime('d-m-Y H:i'),
                        TextEntry::make('total_sick')
                            ->label('Total Sakit')
                            ->state(fn() => (int) PayrollDetail::where('payroll_id', $this->record->id)->sum('sick_leave_count')),
                        TextEntry::make('total_halfday')
                            ->label('Total Halfday')
                            ->state(fn() => (int) PayrollDetail::where('payroll_id', $this->record->id)->sum('halfday_count')),
                        TextEntry::make('total_leave')
                            ->label('Total Ijin/Alfa')
                            ->state(fn() => (int) PayrollDetail::where('payroll_id', $this->record->id)->sum('leave_count')),
                        TextEntry::make('total_cuti')
                            ->label('Total Cuti')
                            ->state(fn() => (int) PayrollDetail::where('payroll_id', $this->record->id)->sum('cuti_count')),
                        TextEntry::make('grand_total_salary')
                            ->label('Total Gaji Dibayar')
                            ->state(function () {
                                $details = PayrollDetail::where('payroll_id', $this->record->id)->get();
                                $sum = $details->sum(function ($d) {
                                    $bonusLembur = $d->overtime_count * $d->overtime_multiplier;
                                    $bonusVisitSolo = $d->visit_solo_count * 10000;
                                    $bonusVisitLuar = $d->visit_luar_solo_count * 15000;
                                    $cutSakit = $d->sick_leave_count * 0.5 * $d->salary / 25;
                                    $cutHalfday = $d->halfday_count * 0.5 * $d->salary / 25;
                                    $cutIjin = $d->leave_count * $d->salary / 25;

                                    return $d->salary + $d->bonus_position + $d->bonus_transport + $d->bonus_pulsa + $d->bonus_competency + $bonusLembur + $bonusVisitSolo + $bonusVisitLuar + $d->bonus_lain - $d->cut_bpjs_kesehatan - $d->cut_bpjs_ketenagakerjaan - $d->cut_lain - $d->cut_hutang - $cutSakit - $cutHalfday - $cutIjin;
                                });

                                return 'Rp ' . number_format($sum, 0, ',', '.');
                            }),
                    ])->columns(3),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('add_non_staff')
                ->label('Tambah Non Staff')
                ->icon('heroicon-o-user-plus')
                ->color('warning')
                ->form([
                    TextInput::make('nama_non_staff')
                        ->label('Nama Non Staff')
                        ->required(),
                    TextInput::make('salary')
                        ->label('Salary')
                        ->numeric()
                        ->prefix('Rp')
                        ->required(),
                ])
                ->action(function (array $data) {
                    PayrollDetail::create([
                        'payroll_id' => $this->record->id,
                        'nama_non_staff' => $data['nama_non_staff'],
                        'salary' => $data['salary'],
                        'bonus_position' => 0,
                        'bonus_competency' => 0,
                        'bonus_transport' => 0,
                        'bonus_pulsa' => 0,
                        'overtime_count' => 0,
                        'overtime_multiplier' => 0,
                        'visit_solo_count' => 0,
                        'visit_luar_solo_count' => 0,
                        'sick_leave_count' => 0,
                        'halfday_count' => 0,
                        'leave_count' => 0,
                        'cuti_count' => 0,
                        'cut_bpjs_kesehatan' => 0,
                        'cut_bpjs_ketenagakerjaan' => 0,
                        'cut_lain' => 0,
                        'cut_hutang' => 0,
                        'bonus_lain' => 0,
                    ]);

                    Notification::make()
                        ->title('Data non staff berhasil ditambahkan')
                        ->success()
                        ->send();
                }),
            Actions\Action::make('export_excel')
                ->label('Export Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->url(fn() => route('exports.payroll.excel', ['payroll' => $this->record->id]))
                ->openUrlInNewTab(false),
            Actions\Action::make('cut_off')
                ->label('Cut Off Payroll')
                ->icon('heroicon-o-scissors')
                ->color('primary')
                ->requiresConfirmation()
                ->action(function () {
                    $payroll = $this->record;
                    $periode = Carbon::parse($payroll->payroll_date);
                    $year = (int) $periode->format('Y');
                    $month = (int) $periode->format('m');

                    DB::transaction(function () use ($payroll, $year, $month) {
                        PayrollDetail::where('payroll_id', $payroll->id)->delete();

                        $staffList = Staff::where('is_active', true)->get();

                        foreach ($staffList as $staff) {
                            $salary = (float) ($staff->salary ?? 0);
                            $bonusPosition = (float) optional($staff->positionReference)->salary ?? 0;

                            $validCompetencyCount = StaffCompetency::where('staff_id', $staff->id)
                                ->whereDate('date_of_expiry', '>=', Carbon::create($year, $month, 1)->endOfMonth()->toDateString())
                                ->count();
                            $bonusCompetency = (int) $validCompetencyCount * 30000;

                            $attendanceQuery = StaffAttendance::where('staff_id', $staff->id)
                                ->whereYear('tanggal', $year)
                                ->whereMonth('tanggal', $month);

                            $overtimeCount = (float) (clone $attendanceQuery)->sum('durasi_lembur');
                            $visitSoloCount = (int) (clone $attendanceQuery)->sum('visit_solo_count');
                            $visitLuarSoloCount = (int) (clone $attendanceQuery)->sum('visit_luar_solo_count');
                            $sickLeaveCount = (int) (clone $attendanceQuery)->where('status', 'sakit')->count();
                            $halfdayCount = (int) (clone $attendanceQuery)->where('status', 'halfday')->count();
                            $leaveCount = (int) (clone $attendanceQuery)->whereIn('status', ['izin', 'alfa'])->count();
                            $cutiCount = (int) (clone $attendanceQuery)->whereIn('status', ['cuti'])->count();

                            PayrollDetail::create([
                                'payroll_id' => $payroll->id,
                                'staff_id' => $staff->id,
                                'salary' => $salary,
                                'bonus_position' => $bonusPosition,
                                'bonus_competency' => $bonusCompetency,
                                'overtime_count' => $overtimeCount,
                                'overtime_multiplier' => 14000,
                                'visit_solo_count' => $visitSoloCount,
                                'visit_luar_solo_count' => $visitLuarSoloCount,
                                'sick_leave_count' => $sickLeaveCount,
                                'halfday_count' => $halfdayCount,
                                'leave_count' => $leaveCount,
                                'cuti_count' => $cutiCount,
                                'cut_bpjs_kesehatan' => 0,
                                'cut_bpjs_ketenagakerjaan' => 0,
                                'cut_lain' => 0,
                                'cut_hutang' => 0,
                                'bonus_transport' => 0,
                                'bonus_pulsa' => 0,
                                'bonus_lain' => 0,
                            ]);
                        }
                    });

                    Notification::make()
                        ->title('Cut off payroll berhasil diperbarui')
                        ->success()
                        ->send();

                    $this->redirect(PayrollResource::getUrl('detail', ['record' => $this->record]));
                }),
            Actions\Action::make('send_all_whatsapp_pdf')
                ->label('Kirim Semua PDF ke WA')
                ->icon('heroicon-o-paper-airplane')
                ->color('info')
                ->requiresConfirmation()
                ->modalHeading('Kirim Semua Slip Gaji PDF via WhatsApp')
                ->modalDescription('Apakah Anda yakin ingin mengirim slip gaji PDF ke semua staff yang memiliki nomor WhatsApp? Proses akan berjalan di background.')
                ->modalSubmitActionLabel('Kirim Semua PDF')
                ->action(function () {
                    $details = PayrollDetail::with('staff')
                        ->where('payroll_id', $this->record->id)
                        ->whereHas('staff', function ($query) {
                            $query->whereNotNull('phone')->where('phone', '!=', '');
                        })
                        ->get();

                    if ($details->isEmpty()) {
                        Notification::make()
                            ->title('Tidak ada data untuk dikirim')
                            ->warning()
                            ->send();

                        return;
                    }

                    // Dispatch setiap pengiriman sebagai Job terpisah (background)
                    foreach ($details as $detail) {
                        SendPayslipPdf::dispatch($detail->id);
                    }

                    Notification::make()
                        ->title('Pengiriman Dijadwalkan')
                        ->body("{$details->count()} slip gaji akan dikirim via WhatsApp di background. Cek log untuk status pengiriman.")
                        ->success()
                        ->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(PayrollDetail::query()->where('payroll_id', $this->record->id))
            ->columns([
                TextColumn::make('index')
                    ->label('No')
                    ->state(fn($record, $rowLoop) => $rowLoop->iteration)
                    ->alignCenter()
                    ->extraHeaderAttributes(self::stickyColumn(left: 0, width: 60))
                    ->extraCellAttributes(self::stickyColumn(left: 0, width: 60)),

                TextColumn::make('staff.name')
                    ->label('Nama Staff')
                    ->getStateUsing(fn($record) => $record->staff_id ? $record->staff->name : $record->nama_non_staff)
                    ->sortable()
                    ->searchable()
                    ->extraHeaderAttributes(self::stickyColumn(left: 60, width: 200, isLast: true))
                    ->extraCellAttributes(self::stickyColumn(left: 60, width: 200, isLast: true)),

                TextColumn::make('salary')
                    ->label('Gaji Pokok')
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd()
                    ->sortable(),

                TextColumn::make('bonus_position')
                    ->label('TUNJAB')
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd()
                    ->sortable(),

                TextColumn::make('bonus_competency')
                    ->label('TUNKOMP')
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd()
                    ->sortable(),

                TextColumn::make('sick_leave_count')
                    ->label('Sakit')
                    ->alignCenter()
                    ->sortable(),

                TextColumn::make('halfday_count')
                    ->label('Tengah Hari')
                    ->alignCenter()
                    ->sortable(),

                TextColumn::make('leave_count')
                    ->label('Ijin/Alfa')
                    ->alignCenter()
                    ->sortable(),

                TextColumn::make('cuti_count')
                    ->label('Cuti')
                    ->alignCenter()
                    ->sortable(),

                TextColumn::make('overtime_count')
                    ->label('Lembur')
                    ->alignCenter()
                    ->sortable(),

                TextColumn::make('bonus_lembur')
                    ->label('Bonus Lembur')
                    ->getStateUsing(fn($record) => $record->overtime_count * $record->overtime_multiplier)
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd()
                    ->sortable(),

                TextColumn::make('visit_solo_count')
                    ->label('T. Solo')
                    ->alignCenter()
                    ->sortable()
                    ->visible(fn() => PayrollDetail::where('payroll_id', $this->record->id)->sum('visit_solo_count') > 0),

                TextColumn::make('visit_luar_solo_count')
                    ->label('T. Luar Solo')
                    ->alignCenter()
                    ->sortable()
                    ->visible(fn() => PayrollDetail::where('payroll_id', $this->record->id)->sum('visit_luar_solo_count') > 0),

                TextColumn::make('bonus_visit_solo')
                    ->label('Bonus Visit Solo')
                    ->getStateUsing(fn($record) => $record->visit_solo_count * 10000)
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd()
                    ->sortable()
                    ->visible(fn() => PayrollDetail::where('payroll_id', $this->record->id)->sum('visit_solo_count') > 0),

                TextColumn::make('bonus_visit_luar')
                    ->label('Bonus Visit Luar')
                    ->getStateUsing(fn($record) => $record->visit_luar_solo_count * 15000)
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd()
                    ->sortable()
                    ->visible(fn() => PayrollDetail::where('payroll_id', $this->record->id)->sum('visit_luar_solo_count') > 0),

                TextInputColumn::make('bonus_transport')
                    ->label('Tunjangan Transport')
                    ->alignEnd()
                    ->rules(['numeric'])
                    ->sortable(),

                TextInputColumn::make('bonus_pulsa')
                    ->label('Bonus Pulsa')
                    ->alignEnd()
                    ->rules(['numeric'])
                    ->sortable(),

                TextInputColumn::make('bonus_lain')
                    ->label('Bonus Lain')
                    ->alignEnd()
                    ->rules(['numeric'])
                    ->sortable(),

                TextInputColumn::make('cut_bpjs_kesehatan')
                    ->label('Pot. BPJS Kesehatan')
                    ->alignEnd()
                    ->rules(['numeric'])
                    ->sortable(),

                TextInputColumn::make('cut_bpjs_ketenagakerjaan')
                    ->label('Pot. BPJS Ketenagakerjaan')
                    ->alignEnd()
                    ->rules(['numeric'])
                    ->sortable(),

                TextColumn::make('cut_sakit')
                    ->label('Pot. Sakit')
                    ->getStateUsing(fn($record) => $record->sick_leave_count * 0.5 * $record->salary / 25)
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd()
                    ->sortable(),

                TextColumn::make('cut_tengah_hari')
                    ->label('Pot. Tengah Hari')
                    ->getStateUsing(fn($record) => $record->halfday_count * 0.5 * $record->salary / 25)
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd()
                    ->sortable(),

                TextColumn::make('cut_ijin')
                    ->label('Pot. Ijin')
                    ->getStateUsing(fn($record) => $record->leave_count * $record->salary / 25)
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd()
                    ->sortable(),

                TextInputColumn::make('cut_lain')
                    ->label('Pot. Lain')
                    ->alignEnd()
                    ->rules(['numeric'])
                    ->sortable(),

                TextInputColumn::make('cut_hutang')
                    ->label('Pot. Hutang')
                    ->alignEnd()
                    ->rules(['numeric'])
                    ->sortable(),

                TextColumn::make('total_bonus')
                    ->label('Total Bonus')
                    ->getStateUsing(fn($record) => ($record->overtime_count * $record->overtime_multiplier) + ($record->visit_solo_count * 10000) + ($record->visit_luar_solo_count * 15000) + $record->bonus_lain + $record->bonus_transport + $record->bonus_pulsa)
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd()
                    ->sortable(),

                TextColumn::make('total_cut')
                    ->label('Total Pot.')
                    ->getStateUsing(fn($record) => $record->cut_bpjs_kesehatan + $record->cut_bpjs_ketenagakerjaan + $record->cut_lain + $record->cut_hutang + ($record->sick_leave_count * 0.5 * $record->salary / 25) + ($record->halfday_count * 0.5 * $record->salary / 25) + ($record->leave_count * $record->salary / 25))
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd()
                    ->sortable(),

                TextColumn::make('total_salary')
                    ->label('Total Salary')
                    ->getStateUsing(fn($record) => $record->salary + $record->bonus_position + $record->bonus_competency + $record->bonus_transport + $record->bonus_pulsa + ($record->overtime_count * $record->overtime_multiplier) + ($record->visit_solo_count * 10000) + ($record->visit_luar_solo_count * 15000) + $record->bonus_lain - $record->cut_bpjs_kesehatan - $record->cut_bpjs_ketenagakerjaan - $record->cut_lain - $record->cut_hutang - ($record->sick_leave_count * 0.5 * $record->salary / 25) - ($record->halfday_count * 0.5 * $record->salary / 25) - ($record->leave_count * $record->salary / 25))
                    ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
                    ->alignEnd()
                    ->sortable()
                    ->summarize(
                        Summarizer::make()
                            ->label('Total:')
                            ->using(function ($query) {
                                $records = $query->get();
                                $total = $records->sum(function ($record) {
                                    return $record->salary + $record->bonus_position + $record->bonus_competency + $record->bonus_transport + $record->bonus_pulsa + ($record->overtime_count * $record->overtime_multiplier) + ($record->visit_solo_count * 10000) + ($record->visit_luar_solo_count * 15000) + $record->bonus_lain - $record->cut_bpjs_kesehatan - $record->cut_bpjs_ketenagakerjaan - $record->cut_lain - $record->cut_hutang - ($record->sick_leave_count * 0.5 * $record->salary / 25) - ($record->halfday_count * 0.5 * $record->salary / 25) - ($record->leave_count * $record->salary / 25);
                                });

                                return 'Rp ' . number_format($total, 0, ',', '.');
                            })
                    ),
            ])
            ->paginated(false)
            ->striped()
            ->actions([
                DeleteAction::make(),
                Action::make('edit')
                    ->label('Edit')
                    ->icon('heroicon-o-pencil')
                    ->color('primary')
                    ->fillForm(fn($record) => [
                        'salary' => $record->salary,
                        'bonus_position' => $record->bonus_position,
                        'bonus_competency' => $record->bonus_competency,
                        'bonus_transport' => $record->bonus_transport,
                        'bonus_pulsa' => $record->bonus_pulsa,
                        'overtime_count' => $record->overtime_count,
                        'visit_solo_count' => $record->visit_solo_count,
                        'visit_luar_solo_count' => $record->visit_luar_solo_count,
                        'sick_leave_count' => $record->sick_leave_count,
                        'halfday_count' => $record->halfday_count,
                        'leave_count' => $record->leave_count,
                        'cuti_count' => $record->cuti_count,
                        'bonus_lain' => $record->bonus_lain,
                        'cut_bpjs_kesehatan' => $record->cut_bpjs_kesehatan,
                        'cut_bpjs_ketenagakerjaan' => $record->cut_bpjs_ketenagakerjaan,
                        'cut_lain' => $record->cut_lain,
                        'cut_hutang' => $record->cut_hutang,
                    ])
                    ->form([
                        Fieldset::make('Gaji & Bonus')
                            ->schema([
                                TextInput::make('salary')
                                    ->label('Salary')
                                    ->prefix('Rp')
                                    ->numeric()
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Set $set, Get $get) {
                                        $set('total_salary_display', self::formatCurrency((int) round(self::computeTotalSalary($get))));
                                    })
                                    ->default(0)
                                    ->required(),
                                TextInput::make('bonus_position')
                                    ->label('Bonus Position')
                                    ->prefix('Rp')
                                    ->numeric()
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Set $set, Get $get) {
                                        $set('total_salary_display', self::formatCurrency((int) round(self::computeTotalSalary($get))));
                                    })
                                    ->default(0)
                                    ->required(),
                                TextInput::make('bonus_competency')
                                    ->label('Bonus Competency')
                                    ->prefix('Rp')
                                    ->numeric()
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Set $set, Get $get) {
                                        $set('total_salary_display', self::formatCurrency((int) round(self::computeTotalSalary($get))));
                                    })
                                    ->default(0)
                                    ->required(),
                                TextInput::make('bonus_transport')
                                    ->label('Bonus Transport')
                                    ->prefix('Rp')
                                    ->numeric()
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Set $set, Get $get) {
                                        $set('total_salary_display', self::formatCurrency((int) round(self::computeTotalSalary($get))));
                                    })
                                    ->default(0)
                                    ->required(),
                                TextInput::make('bonus_pulsa')
                                    ->label('Bonus Pulsa')
                                    ->prefix('Rp')
                                    ->numeric()
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Set $set, Get $get) {
                                        $set('total_salary_display', self::formatCurrency((int) round(self::computeTotalSalary($get))));
                                    })
                                    ->default(0)
                                    ->required(),
                                TextInput::make('bonus_lain')
                                    ->label('Bonus Lain')
                                    ->numeric()
                                    ->prefix('Rp')
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Set $set, Get $get) {
                                        $set('total_salary_display', self::formatCurrency((int) round(self::computeTotalSalary($get))));
                                    })
                                    ->default(0)
                                    ->required(),
                            ]),
                        Fieldset::make('Absensi & Visit')
                            ->schema([
                                TextInput::make('overtime_count')
                                    ->label('Overtime Count')
                                    ->numeric()
                                    ->suffix('Jam')
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Set $set, Get $get) {
                                        $set('total_salary_display', self::formatCurrency((int) round(self::computeTotalSalary($get))));
                                    })
                                    ->default(0)
                                    ->required(),
                                TextInput::make('sick_leave_count')
                                    ->label('Sick Leave Count')
                                    ->numeric()
                                    ->suffix('Kali')
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Set $set, Get $get) {
                                        $set('total_salary_display', self::formatCurrency((int) round(self::computeTotalSalary($get))));
                                    })
                                    ->default(0)
                                    ->required(),
                                TextInput::make('halfday_count')
                                    ->label('Halfday Count')
                                    ->numeric()
                                    ->suffix('Kali')
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Set $set, Get $get) {
                                        $set('total_salary_display', self::formatCurrency((int) round(self::computeTotalSalary($get))));
                                    })
                                    ->default(0)
                                    ->required(),
                                TextInput::make('leave_count')
                                    ->label('Leave/Alfa Count')
                                    ->numeric()
                                    ->suffix('Kali')
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Set $set, Get $get) {
                                        $set('total_salary_display', self::formatCurrency((int) round(self::computeTotalSalary($get))));
                                    })
                                    ->default(0)
                                    ->required(),
                                TextInput::make('cuti_count')
                                    ->label('Cuti Count')
                                    ->numeric()
                                    ->suffix('Kali')
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Set $set, Get $get) {
                                        $set('total_salary_display', self::formatCurrency((int) round(self::computeTotalSalary($get))));
                                    })
                                    ->default(0)
                                    ->required(),
                                TextInput::make('visit_solo_count')
                                    ->label('Visit Solo Count')
                                    ->numeric()
                                    ->suffix('Kali')
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Set $set, Get $get) {
                                        $set('total_salary_display', self::formatCurrency((int) round(self::computeTotalSalary($get))));
                                    })
                                    ->default(0)
                                    ->required(),
                                TextInput::make('visit_luar_solo_count')
                                    ->label('Visit Luar Solo Count')
                                    ->numeric()
                                    ->suffix('Kali')
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Set $set, Get $get) {
                                        $set('total_salary_display', self::formatCurrency((int) round(self::computeTotalSalary($get))));
                                    })
                                    ->default(0)
                                    ->required(),
                            ]),
                        Fieldset::make('Potongan Lain')
                            ->schema([
                                TextInput::make('cut_bpjs_kesehatan')
                                    ->label('Cut BPJS Kesehatan')
                                    ->numeric()
                                    ->prefix('Rp')
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Set $set, Get $get) {
                                        $set('total_salary_display', self::formatCurrency((int) round(self::computeTotalSalary($get))));
                                    })
                                    ->default(0)
                                    ->required(),
                                TextInput::make('cut_bpjs_ketenagakerjaan')
                                    ->label('Cut BPJS Ketenagakerjaan')
                                    ->numeric()
                                    ->prefix('Rp')
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Set $set, Get $get) {
                                        $set('total_salary_display', self::formatCurrency((int) round(self::computeTotalSalary($get))));
                                    })
                                    ->default(0)
                                    ->required(),
                                TextInput::make('cut_hutang')
                                    ->label('Cut Hutang')
                                    ->numeric()
                                    ->prefix('Rp')
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Set $set, Get $get) {
                                        $set('total_salary_display', self::formatCurrency((int) round(self::computeTotalSalary($get))));
                                    })
                                    ->default(0)
                                    ->required(),
                                TextInput::make('cut_lain')
                                    ->label('Cut Lain')
                                    ->numeric()
                                    ->default(0)
                                    ->prefix('Rp')
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (Set $set, Get $get) {
                                        $set('total_salary_display', self::formatCurrency((int) round(self::computeTotalSalary($get))));
                                    })
                                    ->required(),
                            ]),
                        TextInput::make('total_salary_display')
                            ->label('Total Salary (otomatis)')
                            ->prefix('Rp')
                            ->disabled()
                            ->dehydrated(false)
                            ->afterStateHydrated(function (Set $set, Get $get) {
                                $set('total_salary_display', self::formatCurrency((int) round(self::computeTotalSalary($get))));
                            }),
                    ])

                    ->modalHeading(fn($record) => 'Edit Payroll Gaji - ' . ($record->staff_id ? $record->staff->name : $record->nama_non_staff))
                    ->modalSubmitActionLabel('Simpan')
                    ->action(function ($record, array $data) {
                        $record->update($data);

                        Notification::make()
                            ->title('Berhasil')
                            ->body('Data payroll detail berhasil diperbarui')
                            ->success()
                            ->send();
                    }),

                Action::make('slip_pdf')
                    ->label('Slip PDF')
                    ->icon('heroicon-o-document-text')
                    ->url(fn($record) => route('exports.payroll.payslip', ['detail' => $record->id]))
                    ->openUrlInNewTab(false),

                Action::make('send_whatsapp_pdf')
                    ->label('Kirim PDF ke WA')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('info')
                    ->requiresConfirmation()
                    ->modalHeading('Kirim Slip Gaji PDF via WhatsApp')
                    ->modalDescription(fn($record) => 'Apakah Anda yakin ingin mengirim slip gaji PDF untuk ' . ($record->staff_id ? $record->staff->name : $record->nama_non_staff) . ' ke nomor ' . ($record->staff_id ? $record->staff->phone : $record->no_wa_non_staff) . '?')
                    ->modalSubmitActionLabel('Kirim PDF')
                    ->action(function ($record) {
                        SendPayslipPdf::dispatch($record->id);

                        Notification::make()
                            ->title('Pengiriman Dijadwalkan')
                            ->body('Slip gaji PDF untuk ' . ($record->staff_id ? $record->staff->name : $record->nama_non_staff) . ' akan dikirim via WhatsApp di background.')
                            ->success()
                            ->send();
                    })
                    ->visible(fn($record) => ! empty($record->staff_id ? $record->staff->phone : $record->no_wa_non_staff)),
            ], position: ActionsPosition::BeforeCells);
    }
}

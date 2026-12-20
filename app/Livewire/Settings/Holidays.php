<?php

namespace App\Livewire\Settings;

use App\Actions\Holidays\ImportHolidays;
use App\Enums\HolidayKind;
use App\Models\Holiday;
use App\Services\Holidays\HolidayImportParser;
use App\Services\Holidays\HolidayImportRow;
use App\Services\Holidays\HolidayPrompt;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

use function array_column;
use function array_count_values;
use function array_map;
use function assert;
use function mb_strlen;
use function mb_strtoupper;
use function mb_substr;
use function preg_replace;
use function trim;

/** Os feriados do horário de atendimento: lista com tipo, cadastro à mão, a chave "a empresa fecha" e a importação por JSON. */
#[Title('Feriados')]
class Holidays extends Component
{
    use WithFileUploads;

    public const WEEKDAYS = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];

    public string $holidayDate = '';

    public string $holidayName = '';

    public string $holidayKind = 'manual';

    public string $promptCity = '';

    public string $promptUf = '';

    public string $promptFrom = '';

    public string $promptTo = '';

    /** @var TemporaryUploadedFile|null */
    public $importFile;

    public ?string $importError = null;

    public ?int $imported = null;

    /** @var list<array{date: string, weekday: string, name: string, kind: string, kindLabel: string, state: string, status: string}> */
    #[Locked]
    public array $preview = [];

    public function mount(): void
    {
        $this->authorize('admin');
    }

    /** O erro do campo some quando ele muda; o próximo "Adicionar" valida de novo. */
    public function updated(string $name): void
    {
        $this->resetValidation($name);
    }

    public function addHoliday(): void
    {
        $this->authorize('admin');

        $this->validate([
            'holidayDate' => ['required', 'date_format:Y-m-d', 'unique:holidays,date'],
            'holidayName' => ['required', 'string', 'max:120'],
            'holidayKind' => ['required', Rule::enum(HolidayKind::class)],
        ], [
            'holidayKind.enum' => 'Escolha o tipo do feriado.',
            'holidayKind.required' => 'Escolha o tipo do feriado.',
            'holidayDate.required' => 'Informe a data do feriado.',
            'holidayDate.date_format' => 'Data inválida.',
            'holidayDate.unique' => 'Essa data já está cadastrada.',
            'holidayName.required' => 'Informe o nome do feriado.',
            'holidayName.max' => 'O nome passa de 120 caracteres.',
        ]);

        $kind = HolidayKind::from($this->holidayKind);

        Holiday::create(['date' => $this->holidayDate, 'name' => trim($this->holidayName), 'kind' => $kind, 'closes' => $kind !== HolidayKind::FACULTATIVO]);

        $this->reset('holidayDate', 'holidayName', 'holidayKind');
    }

    /** Troca só o tipo; "a empresa fecha" é decisão separada. */
    public function setKind(int $id, string $kind): void
    {
        $this->authorize('admin');

        $enum = HolidayKind::tryFrom($kind);

        if ($enum !== null) {
            Holiday::query()->whereKey($id)->update(['kind' => $enum]);
        }
    }

    public function removeHoliday(int $id): void
    {
        $this->authorize('admin');

        Holiday::query()->whereKey($id)->delete();
    }

    public function setCloses(int $id, bool $closes): void
    {
        $this->authorize('admin');

        Holiday::query()->whereKey($id)->update(['closes' => $closes]);
    }

    public function updatedPromptUf(): void
    {
        $this->authorize('admin');

        $this->promptUf = mb_substr(mb_strtoupper(preg_replace('/[^\p{L}]/u', '', $this->promptUf) ?? ''), 0, 2);
    }

    public function updatedImportFile(HolidayImportParser $parser): void
    {
        $this->authorize('admin');

        $this->reset('preview', 'importError', 'imported');

        if ($this->importFile === null) {
            return;
        }

        $result = $this->readFile($this->importFile, $parser);
        $this->importError = $result['error'];
        $this->preview = array_map(fn (HolidayImportRow $row): array => $this->previewLine($row), $result['rows']);
    }

    public function import(HolidayImportParser $parser, ImportHolidays $import): void
    {
        $this->authorize('admin');

        if ($this->importFile === null) {
            return;
        }

        $result = $this->readFile($this->importFile, $parser);

        if ($result['error'] !== null) {
            $this->reset('importFile', 'preview');
            $this->importError = $result['error'];

            return;
        }

        $this->imported = $import($result['rows']);
        $this->reset('importFile', 'preview', 'importError');
    }

    public function cancelImport(): void
    {
        $this->authorize('admin');

        $this->reset('importFile', 'preview', 'importError', 'imported');
    }

    /** @return array{error: ?string, rows: list<HolidayImportRow>} */
    private function readFile(TemporaryUploadedFile $file, HolidayImportParser $parser): array
    {
        if (! $file->exists()) {
            return ['error' => 'O arquivo enviado expirou. Envie de novo.', 'rows' => []];
        }

        $this->validate(['importFile' => ['max:100', 'extensions:json']], [
            'importFile.max' => 'Envie um arquivo .json de até 100 KB.',
            'importFile.extensions' => 'Envie um arquivo .json de até 100 KB.',
        ]);

        /** @var list<string> $existing */
        $existing = Holiday::query()->get(['date'])->map(fn (Holiday $holiday) => $holiday->date->format('Y-m-d'))->all();

        return $parser->parse("{$file->get()}", $existing);
    }

    /** @return array{date: string, weekday: string, name: string, kind: string, kindLabel: string, state: string, status: string} */
    private function previewLine(HolidayImportRow $row): array
    {
        $date = $row->date === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', $row->date);

        return [
            'date' => $date?->format('d/m/Y') ?? '—',
            // Data de calendário, sem fuso: o dia da semana vem direto dela.
            'weekday' => $date === null ? '' : self::WEEKDAYS[$date->dayOfWeek],
            'name' => $row->name,
            'kind' => $row->kind === null ? '' : $row->kind->value,
            'kindLabel' => $row->kind === null ? '' : $row->kind->label(),
            'state' => $row->error !== null ? 'error' : ($row->exists ? 'exists' : 'new'),
            'status' => $row->error ?? ($row->exists ? 'Já cadastrado' : 'Novo'),
        ];
    }

    private function promptText(): ?string
    {
        $city = mb_substr(trim($this->promptCity), 0, 80);
        $valid = $city !== '' && mb_strlen($this->promptUf) === 2 && $this->isDate($this->promptFrom) && $this->isDate($this->promptTo) && $this->promptFrom <= $this->promptTo;

        return $valid ? HolidayPrompt::for($city, $this->promptUf, $this->promptFrom, $this->promptTo) : null;
    }

    /** `Y-m-d` de calendário: a volta ao texto igual à entrada recusa 2026-02-31. */
    private function isDate(string $text): bool
    {
        if (! CarbonImmutable::hasFormat($text, 'Y-m-d')) {
            return false;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $text);
        assert($date instanceof CarbonImmutable);

        return $date->format('Y-m-d') === $text;
    }

    public function render(): View
    {
        return view('livewire.settings.holidays', [
            // Agrupado pelo ano da data de calendário (sem fuso), do mais antigo ao mais novo.
            'holidaysByYear' => Holiday::query()->orderBy('date')->get()->groupBy(fn (Holiday $holiday): string => $holiday->date->format('Y')),
            'prompt' => $this->promptText(),
            'counts' => array_count_values(array_column($this->preview, 'state')),
        ]);
    }
}

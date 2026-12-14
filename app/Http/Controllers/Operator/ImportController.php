<?php

namespace App\Http\Controllers\Operator;

use App\Enums\CustomsChannel;
use App\Enums\ImportStatus;
use App\Enums\TransportMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operator\ImportRequest;
use App\Models\Import;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\TariffItem;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** El Operador registra importaciones y las sigue en un tablero por etapas (Core). */
class ImportController extends Controller
{
    /** Tablero: las importaciones del operador agrupadas en 4 etapas. */
    public function index(Request $request): View
    {
        $imports = $request->user()->operatedImports()
            ->with(['client', 'supplier', 'items'])
            ->orderBy('estimated_release_at')
            ->get();

        // El historial se calcula una sola vez y sirve para el pronóstico de todas las tarjetas.
        $history = Import::historicalDeviationByMode();

        // Una columna por etapa, en orden, aunque esté vacía.
        $byPhase = $imports->groupBy(fn (Import $import) => $import->status->phase());

        return view('operator.imports.index', [
            'columns' => collect(ImportStatus::phases())->mapWithKeys(fn (string $phase) => [$phase => $byPhase->get($phase, collect())]),
            'forecasts' => $imports->mapWithKeys(fn (Import $import) => [$import->id => $import->forecast($history)]),
        ]);
    }

    public function create(): View
    {
        return view('operator.imports.form', ['import' => new Import] + $this->formOptions());
    }

    public function store(ImportRequest $request): RedirectResponse
    {
        $import = Import::register($request->validated(), $request->user());

        return redirect()->route('operator.imports.show', $import)
            ->with('success', "Importación {$import->code} registrada. Ahora agrega sus productos.");
    }

    /** Detalle: liquidación, historial y los formularios para registrar eventos y productos. */
    public function show(Request $request, Import $import): View
    {
        $this->ensureOwner($request, $import);

        $import->load(['client', 'operator', 'supplier', 'items.tariffItem', 'events.user']);

        return view('operator.imports.show', [
            'import' => $import,
            'nextStatuses' => $import->status->following(),
            'channels' => CustomsChannel::cases(),
            ...$import->report(),
            ...TariffItem::cascadeOptions(
                (int) $request->old('tariff_section_id'),
                (int) $request->old('tariff_chapter_id'),
            ),
        ]);
    }

    public function edit(Request $request, Import $import): View
    {
        $this->ensureOwner($request, $import);
        abort_unless($import->acceptsChanges(), 403, 'La importación ya fue liberada: su liquidación está cerrada.');

        return view('operator.imports.form', ['import' => $import] + $this->formOptions());
    }

    public function update(ImportRequest $request, Import $import): RedirectResponse
    {
        $import->update($request->validated());

        return redirect()->route('operator.imports.show', $import)
            ->with('success', "Importación {$import->code} actualizada.");
    }

    /** Solo se elimina una importación recién registrada: con la carga en camino ya hay historial que cuidar. */
    public function destroy(Request $request, Import $import): RedirectResponse
    {
        $this->ensureOwner($request, $import);

        if ($import->status !== ImportStatus::Registrada) {
            return back()->with('error', "No se puede eliminar {$import->code}: la carga ya fue embarcada.");
        }

        $import->delete();   // sus productos y eventos se borran en cascada (cascadeOnDelete)

        return redirect()->route('operator.imports.index')
            ->with('success', "Importación {$import->code} eliminada.");
    }

    /** Cada operador trabaja solo con las importaciones que registró. */
    private function ensureOwner(Request $request, Import $import): void
    {
        abort_unless($import->isOperatedBy($request->user()), 403, 'Esta importación la gestiona otro operador.');
    }

    /** Listas de los dropdowns del formulario: ninguna clave foránea se escribe a mano. */
    private function formOptions(): array
    {
        return [
            'clients' => User::where('role_id', Role::idFor(Role::CLIENT))->orderBy('company_name')->get(),
            'suppliers' => Supplier::orderBy('name')->get(),
            'transportModes' => TransportMode::cases(),
            'incoterms' => config('catalogs.incoterms'),
        ];
    }
}

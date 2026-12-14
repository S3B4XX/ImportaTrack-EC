@props(['sections', 'chapters', 'items'])

{{--
    Dropdowns en cascada Sección → Capítulo → Partida (simulador y productos de una importación).
    - Con JavaScript: initCascades() de app.js pide cada lista en JSON a TariffCatalogController.
    - Sin JavaScript (o al volver con un error): el controlador ya manda las listas armadas
      (TariffItem::cascadeOptions) y aquí se marcan las opciones elegidas.
    Los data-*-text cambian los mensajes del tercer nivel: ahí se cargan partidas, no capítulos.
--}}
<x-field name="tariff_section_id" label="Sección del arancel" required>
    <x-input type="select" name="tariff_section_id" required
             data-cascade-target="tariff_chapter_id" data-cascade-url="{{ route('tariff.chapters', '__ID__') }}">
        <option value="">Selecciona una sección</option>
        @foreach ($sections as $section)
            <option value="{{ $section->id }}" @selected(old('tariff_section_id', request('tariff_section_id')) == $section->id)>
                {{ $section->code }} — {{ $section->name }}
            </option>
        @endforeach
    </x-input>
</x-field>

<x-field name="tariff_chapter_id" label="Capítulo" required>
    <x-input type="select" name="tariff_chapter_id" required :disabled="$chapters->isEmpty()"
             data-cascade-target="tariff_item_id" data-cascade-url="{{ route('tariff.items', '__ID__') }}">
        @if ($chapters->isEmpty())
            <option value="">Primero elige una sección</option>
        @else
            <option value="">Selecciona un capítulo</option>
            @foreach ($chapters as $chapter)
                <option value="{{ $chapter->id }}" @selected(old('tariff_chapter_id', request('tariff_chapter_id')) == $chapter->id)>
                    {{ $chapter->code }} — {{ $chapter->name }}
                </option>
            @endforeach
        @endif
    </x-input>
</x-field>

<x-field name="tariff_item_id" label="Partida arancelaria" required hint="Cada partida tiene su propio % de Ad Valorem.">
    <x-input type="select" name="tariff_item_id" required :disabled="$items->isEmpty()"
             data-empty-text="Primero elige un capítulo" data-loading-text="Cargando partidas…"
             data-choose-text="Selecciona una partida" data-error-text="No se pudieron cargar las partidas">
        @if ($items->isEmpty())
            <option value="">Primero elige un capítulo</option>
        @else
            <option value="">Selecciona una partida</option>
            @foreach ($items as $item)
                <option value="{{ $item->id }}" @selected(old('tariff_item_id', request('tariff_item_id')) == $item->id)>
                    {{ $item->formatted_code }} — {{ $item->option_name }}
                </option>
            @endforeach
        @endif
    </x-input>
</x-field>

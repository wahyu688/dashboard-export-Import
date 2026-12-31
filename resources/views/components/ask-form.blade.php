@props(['source', 'sources' => null, 'value' => '', 'ready' => true])
{{-- $sources diisi bila sumbernya boleh dipilih; tanpa itu dipakai sumber yang sedang dibuka. --}}
<form method="POST" action="{{ route('ask.store') }}" {{ $attributes->class('flex flex-wrap items-start gap-2.5') }}>
    @csrf
    <div class="min-w-0 flex-[1_1_18rem]">
        <label for="question" class="sr-only">Pertanyaan</label>
        <input id="question" name="question" value="{{ old('question', $value) }}" required minlength="5" maxlength="300" autocomplete="off" class="input"
            placeholder="Contoh: berapa ekspor ke Jepang tahun 2024?" @error('question') aria-invalid="true" aria-describedby="question-error" @enderror>
        @error('question')
            <p id="question-error" class="mt-1.5 text-sm font-medium text-bad">{{ $message }}</p>
        @enderror
    </div>
    @if ($sources)
        <label for="source" class="sr-only">Sumber</label>
        <select id="source" name="source" class="input sm:w-68">
            @foreach ($sources as $code => $name)
                <option value="{{ $code }}" @selected($code === $source->code)>{{ $name }}</option>
            @endforeach
        </select>
    @else
        <input type="hidden" name="source" value="{{ $source->code }}">
    @endif
    <button class="btn btn-primary" @disabled(! $ready)>Tanya</button>
</form>

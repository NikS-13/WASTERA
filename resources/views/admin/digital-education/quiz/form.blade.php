@extends('layouts.admin')

@section('title', $question->exists ? 'Edit Soal Kuis' : 'Tambah Soal Kuis')
@section('breadcrumb', 'DIGITALISASI & EDUKASI / KUIS / '.($question->exists ? 'EDIT' : 'TAMBAH'))

@section('content')
    @include('admin.digital-education.navigation')
    <div class="internal-page-heading">
        <div><span class="internal-eyebrow">KUIS EDUKASI</span><h1>{{ $question->exists ? 'Edit soal' : 'Tambah soal' }}</h1><p>Pilihan jawaban ditampilkan sesuai urutan A, B, C. Hanya soal terbit yang masuk ke kuis publik.</p></div>
        <a class="internal-button internal-button-secondary" href="{{ route('admin.digital-education.quiz.index') }}">Kembali</a>
    </div>
    <section class="internal-panel internal-form-panel">
        <form method="POST" action="{{ $question->exists ? route('admin.digital-education.quiz.update', $question) : route('admin.digital-education.quiz.store') }}">
            @csrf
            @if ($question->exists) @method('PUT') @endif
            <div class="internal-form-grid">
                @php($oldQuestion = old('question'))
                <div class="internal-field internal-field-full"><label for="quiz-question">Pertanyaan</label><textarea id="quiz-question" name="question" rows="3" maxlength="1000" required>{{ is_string($oldQuestion) ? $oldQuestion : $question->question }}</textarea>@error('question')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
                @foreach (['a' => 'A', 'b' => 'B', 'c' => 'C'] as $option => $label)
                    @php($field = 'option_'.$option)
                    @php($oldOption = old($field))
                    <div class="internal-field internal-field-full"><label for="quiz-option-{{ $option }}">Pilihan {{ $label }}</label><textarea id="quiz-option-{{ $option }}" name="{{ $field }}" rows="2" maxlength="500" required>{{ is_string($oldOption) ? $oldOption : $question->{$field} }}</textarea>@error($field)<small class="internal-field-error">{{ $message }}</small>@enderror</div>
                @endforeach
                <div class="internal-field"><label for="quiz-correct-option">Jawaban benar</label><select id="quiz-correct-option" name="correct_option" required>@foreach (['a' => 'A', 'b' => 'B', 'c' => 'C'] as $option => $label)<option value="{{ $option }}" @selected(old('correct_option', $question->correct_option) === $option)>{{ $label }}</option>@endforeach</select>@error('correct_option')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
                <div class="internal-field"><label for="quiz-sort-order">Urutan tampil</label><input id="quiz-sort-order" name="sort_order" type="number" min="0" max="65535" value="{{ old('sort_order', $question->sort_order ?? 0) }}" required>@error('sort_order')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
                @php($oldExplanation = old('explanation'))
                <div class="internal-field internal-field-full"><label for="quiz-explanation">Pembahasan</label><textarea id="quiz-explanation" name="explanation" rows="4" maxlength="2000" required>{{ is_string($oldExplanation) ? $oldExplanation : $question->explanation }}</textarea>@error('explanation')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
                <div class="internal-field internal-field-full"><label class="internal-checkbox"><input type="checkbox" name="is_published" value="1" @checked(old('is_published', $question->is_published))> Terbitkan soal</label>@error('is_published')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
            </div>
            <div class="internal-form-actions"><button class="internal-button" type="submit">Simpan soal</button><a class="internal-button internal-button-secondary" href="{{ route('admin.digital-education.quiz.index') }}">Batal</a></div>
        </form>
    </section>
@endsection

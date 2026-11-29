@extends('layouts.admin')

@section('title', 'Kelola Kuis Edukasi')
@section('breadcrumb', 'DIGITALISASI & EDUKASI / KUIS')

@section('content')
    @include('admin.digital-education.navigation')
    @php($failedModalId = old('_modal_id'))
    @php($failedModalId = is_string($failedModalId) && ctype_digit($failedModalId) && strlen($failedModalId) <= 20 ? $failedModalId : '')
    @php($failedModalQuestion = $failedModalId !== '' ? $questions->firstWhere('id', (int) $failedModalId) : null)
    @php($failedModalIsCreate = old('_modal_id') === 'create')
    @php($failedModalIsOpenable = $failedModalIsCreate || $failedModalQuestion !== null)
    @php($failedModalAction = $failedModalQuestion ? route('admin.digital-education.quiz.update', $failedModalQuestion) : route('admin.digital-education.quiz.store'))
    @php($modalPublished = $errors->any() && $failedModalIsOpenable ? old('is_published') === '1' : ($failedModalQuestion?->is_published ?? true))
    <div class="internal-page-heading">
        <div><span class="internal-eyebrow">DIGITALISASI &amp; EDUKASI</span><h1>Soal kuis edukasi</h1><p>Kelola pertanyaan, pilihan jawaban, pembahasan, urutan, dan status publikasi kuis.</p></div>
        <div class="internal-heading-actions">
            <button class="internal-button" type="button" data-open-quiz-modal="create" data-store-action="{{ route('admin.digital-education.quiz.store') }}" data-next-sort-order="{{ (int) $questions->max('sort_order') + 1 }}">Tambah soal</button>
        </div>
    </div>
    @include('admin.digital-education._page-content-sections')
    <section class="internal-panel">
        <div class="internal-table-wrap">
            <table class="internal-table">
                <thead><tr><th>Soal</th><th>Jawaban benar</th><th>Urutan</th><th>Status</th><th>Tindakan</th></tr></thead>
                <tbody>
                    @forelse ($questions as $question)
                        <tr>
                            <td><strong>{{ $question->question }}</strong><small>{{ \Illuminate\Support\Str::limit($question->explanation, 150) }}</small></td>
                            <td>{{ strtoupper($question->correct_option) }}</td>
                            <td>{{ $question->sort_order }}</td>
                            <td><span class="internal-status-pill {{ $question->is_published ? 'is-active' : 'is-inactive' }}">{{ $question->is_published ? 'Terbit' : 'Draft' }}</span></td>
                            <td>
                                <div class="internal-action-group">
                                    <button
                                        class="internal-table-link"
                                        type="button"
                                        data-open-quiz-modal="edit"
                                        data-update-action="{{ route('admin.digital-education.quiz.update', $question) }}"
                                        data-question-id="{{ $question->id }}"
                                        data-question="{{ $question->question }}"
                                        data-option-a="{{ $question->option_a }}"
                                        data-option-b="{{ $question->option_b }}"
                                        data-option-c="{{ $question->option_c }}"
                                        data-correct-option="{{ $question->correct_option }}"
                                        data-explanation="{{ $question->explanation }}"
                                        data-sort-order="{{ $question->sort_order }}"
                                        data-is-published="{{ $question->is_published ? '1' : '0' }}"
                                    >Edit</button>
                                    <button
                                        class="internal-table-link internal-danger-link"
                                        type="button"
                                        data-open-delete-dialog
                                        data-delete-action="{{ route('admin.digital-education.quiz.destroy', $question) }}"
                                        data-delete-title="Hapus soal kuis ini?"
                                    >Hapus</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="internal-table-empty" colspan="5">Belum ada soal kuis.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <dialog class="internal-modal public-content-modal digital-education-modal" aria-labelledby="quiz-modal-title" data-quiz-dialog @if ($errors->any() && $failedModalIsOpenable) data-open-education-modal-on-load @endif>
        <div class="internal-modal-shell">
            <div class="internal-modal-heading">
                <div><span class="internal-eyebrow">KELOLA KUIS EDUKASI</span><h2 id="quiz-modal-title" data-quiz-modal-title>{{ $failedModalQuestion ? 'Edit soal' : 'Tambah soal' }}</h2></div>
                <button class="internal-modal-close" type="button" aria-label="Tutup modal" data-close-dialog>×</button>
            </div>
            <form method="POST" action="{{ $failedModalAction }}" data-quiz-form data-live-education-preview data-async-internal-action="1" data-store-action="{{ route('admin.digital-education.quiz.store') }}" data-next-sort-order="{{ (int) $questions->max('sort_order') + 1 }}">
                @csrf
                <input type="hidden" name="_method" value="PUT" data-quiz-method @disabled(! $failedModalQuestion)>
                <input type="hidden" name="_modal_id" value="{{ $failedModalQuestion ? $failedModalQuestion->id : 'create' }}" data-quiz-modal-id>
                <div class="public-content-editor-layout">
                    <div class="public-content-fields education-management-fields">
                        <div class="internal-field">
                            <label for="quiz-question">Pertanyaan</label>
                            <textarea id="quiz-question" name="question" rows="3" maxlength="1000" required data-quiz-preview-input>{{ old('question', '') }}</textarea>
                            @error('question')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                        @foreach (['a' => 'A', 'b' => 'B', 'c' => 'C'] as $option => $label)
                            @php($field = 'option_'.$option)
                            <div class="internal-field">
                                <label for="quiz-option-{{ $option }}">Pilihan {{ $label }}</label>
                                <textarea id="quiz-option-{{ $option }}" name="{{ $field }}" rows="2" maxlength="500" required data-quiz-preview-input>{{ old($field, '') }}</textarea>
                                @error($field)<small class="internal-field-error">{{ $message }}</small>@enderror
                            </div>
                        @endforeach
                        <div class="internal-form-grid">
                            <div class="internal-field">
                                <label for="quiz-correct-option">Jawaban benar</label>
                                <select id="quiz-correct-option" name="correct_option" required data-quiz-preview-input>
                                    @foreach (['a' => 'A', 'b' => 'B', 'c' => 'C'] as $option => $label)
                                        <option value="{{ $option }}" @selected(old('correct_option', $failedModalQuestion?->correct_option ?? 'a') === $option)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('correct_option')<small class="internal-field-error">{{ $message }}</small>@enderror
                            </div>
                            <div class="internal-field">
                                <label for="quiz-sort-order">Urutan tampil</label>
                                <input id="quiz-sort-order" name="sort_order" type="number" min="0" max="65535" value="{{ old('sort_order', $failedModalQuestion?->sort_order ?? ((int) $questions->max('sort_order') + 1)) }}" required>
                                @error('sort_order')<small class="internal-field-error">{{ $message }}</small>@enderror
                            </div>
                        </div>
                        <div class="internal-field">
                            <label for="quiz-explanation">Pembahasan</label>
                            <textarea id="quiz-explanation" name="explanation" rows="4" maxlength="2000" required data-quiz-preview-input>{{ old('explanation', '') }}</textarea>
                            @error('explanation')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="internal-field">
                            <label class="internal-checkbox"><input type="checkbox" name="is_published" value="1" @checked($modalPublished) data-quiz-preview-published> Terbitkan soal</label>
                            @error('is_published')<small class="internal-field-error">{{ $message }}</small>@enderror
                        </div>
                    </div>
                    <aside class="public-content-preview education-content-preview">
                        <span class="public-content-preview-kicker">PRATINJAU FRONTEND · SOAL YANG DIKELOLA</span>
                        <iframe class="public-content-live-frame education-live-frame" title="Pratinjau soal kuis publik" data-quiz-live-frame data-preview-src="{{ route('guest.quiz') }}" loading="lazy"></iframe>
                        <p class="public-content-preview-status" role="status" aria-live="polite" data-quiz-preview-status>Memuat tampilan soal publik…</p>
                    </aside>
                </div>
                <div class="internal-modal-actions">
                    <button class="internal-button" type="submit">Simpan soal</button>
                    <button class="internal-button internal-button-secondary" type="button" data-close-dialog>Batal</button>
                </div>
            </form>
        </div>
    </dialog>

    <dialog class="internal-modal internal-delete-dialog" aria-labelledby="delete-quiz-title" data-delete-content-dialog>
        <div class="internal-modal-shell">
            <div class="internal-modal-heading">
                <div><span class="internal-eyebrow">KONFIRMASI</span><h2 id="delete-quiz-title" data-delete-title>Hapus soal?</h2></div>
                <button class="internal-modal-close" type="button" aria-label="Tutup modal" data-close-dialog>×</button>
            </div>
            <p class="internal-modal-description">Soal yang dihapus tidak dapat dipulihkan.</p>
            <form method="POST" action="" data-delete-content-form data-async-internal-action="1">
                @csrf
                @method('DELETE')
                <div class="internal-modal-actions">
                    <button class="internal-button internal-button-danger" type="submit">Hapus soal</button>
                    <button class="internal-button internal-button-secondary" type="button" data-close-dialog>Batal</button>
                </div>
            </form>
        </div>
    </dialog>
@endsection

@extends('guest_public.layouts.guest')

@section('title', 'Kuis Edukasi Limbah')

@section('content')
    <section class="page-hero" data-public-preview-section="hero"><div class="container">
        <div class="breadcrumb"><a href="{{ route('guest.home') }}">Beranda</a><span>/</span><a href="{{ route('guest.education') }}">Edukasi Limbah</a><span>/</span> Kuis</div>
        <div class="page-hero-grid"><div><div class="eyebrow"><span class="status-dot"></span> {{ $pageContent['hero']['eyebrow'] }}</div><h1>{{ $pageContent['hero']['headline_before'] }} <em>{{ $pageContent['hero']['headline_emphasis'] }}</em></h1></div><p>{{ $pageContent['hero']['description'] }}</p></div>
    </div></section>
    <section class="section"><div class="container quiz-container">
        <div class="pixel-quiz-arena" data-quiz-arena data-public-preview-section="arena settings" data-public-content-collection="quiz" data-quiz-seconds-per-question="{{ $pageContent['settings']['seconds_per_question'] }}">
            <section class="pixel-quiz-start" data-quiz-start aria-labelledby="quiz-start-title">
                <div class="pixel-quiz-start-art" aria-hidden="true"><span class="quiz-pixel-spark quiz-pixel-spark-one"></span><span class="quiz-pixel-spark quiz-pixel-spark-two"></span><span class="quiz-pixel-crate"></span><span class="quiz-pixel-badge">B3</span><span class="quiz-pixel-start-shield">?</span></div>
                <div class="pixel-quiz-start-copy">
                    <span class="pixel-quiz-eyebrow"><span aria-hidden="true">▣</span> <span>{{ $pageContent['arena']['eyebrow'] }}</span> · {{ $questions->count() }} PERTANYAAN</span>
                    <h2 id="quiz-start-title">{{ $pageContent['arena']['headline_before'] }}<br><em>{{ $pageContent['arena']['headline_emphasis'] }}</em></h2>
                    <p>{{ $pageContent['arena']['description'] }}</p>
                    <div class="pixel-quiz-rules"><span><i class="pixel-quiz-icon pixel-quiz-icon-clock" aria-hidden="true"></i><strong data-quiz-seconds-label>{{ $pageContent['settings']['seconds_per_question'] }}</strong> detik / soal</span><span><i class="pixel-quiz-icon pixel-quiz-icon-spark" aria-hidden="true"></i>Bonus kecepatan</span><span><i class="pixel-quiz-icon pixel-quiz-icon-book" aria-hidden="true"></i>Pembahasan di akhir</span></div>
                    @if ($questions->isNotEmpty())
                        <button class="button button-primary pixel-quiz-start-button" type="button" data-quiz-start-button>{{ $pageContent['arena']['start_label'] }} <span class="pixel-play-icon" aria-hidden="true"></span></button>
                    @else
                        <p role="status">Soal kuis belum tersedia. Silakan kembali lagi nanti.</p>
                    @endif
                </div>
            </section>

            <section class="pixel-quiz-game" data-quiz-game hidden aria-label="Permainan kuis">
                <header class="pixel-quiz-hud">
                    <div class="pixel-quiz-player"><span class="pixel-quiz-player-avatar" aria-hidden="true">W</span><span><strong>Penjelajah WASTERA</strong><small>MODE BELAJAR</small></span></div>
                    <div class="pixel-quiz-score"><span>SKOR</span><strong data-quiz-score>00000</strong></div>
                    <div class="pixel-quiz-streak"><span class="pixel-quiz-icon pixel-quiz-icon-spark" aria-hidden="true"></span><span><strong data-quiz-streak>0</strong><small>BERUNTUN</small></span></div>
                </header>
                <div class="pixel-quiz-progress">
                    <div class="pixel-quiz-progress-copy"><span data-quiz-progress-label>SOAL 1 DARI {{ $questions->count() }}</span><span class="pixel-quiz-progress-meter" data-quiz-progress-meter>0%</span></div>
                    <div class="pixel-quiz-progress-track" role="progressbar" aria-label="Progres kuis" aria-valuemin="0" aria-valuemax="{{ $questions->count() }}" aria-valuenow="0" data-quiz-progress><span data-quiz-progress-fill></span></div>
                </div>
                <div class="pixel-quiz-timer" data-quiz-timer-wrap>
                    <span class="pixel-quiz-timer-icon pixel-quiz-icon pixel-quiz-icon-clock" aria-hidden="true"></span>
                    <span class="pixel-quiz-timer-track"><span data-quiz-timer-fill></span></span>
                    <strong data-quiz-timer role="timer" aria-live="off">{{ $pageContent['settings']['seconds_per_question'] }}</strong>
                </div>

                <form class="pixel-quiz-form" data-waste-quiz>
                    @foreach ($questions as $question)
                        <fieldset class="quiz-question" data-correct="{{ $question->correct_option }}" data-explanation="{{ $question->explanation }}" data-public-quiz-question-id="{{ $question->id }}">
                            <legend><span>{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span> {{ $question->question }}</legend>
                            @foreach (['a' => 'A', 'b' => 'B', 'c' => 'C'] as $option => $label)
                                @php($field = 'option_'.$option)
                                <label data-option="{{ $label }}"><input type="radio" name="q{{ $question->id }}" value="{{ $option }}"><span>{{ $question->{$field} }}</span></label>
                            @endforeach
                        </fieldset>
                    @endforeach
                    <div class="pixel-quiz-feedback" data-quiz-feedback role="status" aria-live="polite" hidden></div>
                    <div class="pixel-quiz-controls"><span class="pixel-quiz-controls-note">Pilih satu jawaban untuk mengunci pilihanmu.</span><button class="button button-primary pixel-quiz-next" type="button" data-quiz-next disabled>Lanjut <span class="pixel-action-marker" aria-hidden="true"></span></button></div>
                </form>
            </section>

            <section class="pixel-quiz-result" data-quiz-result role="status" aria-live="polite" tabindex="-1" hidden></section>
        </div>
    </div></section>
@endsection

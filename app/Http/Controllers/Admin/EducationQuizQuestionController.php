<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EducationQuizQuestion;
use App\Services\AuditTrail;
use App\Services\PublicPageContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EducationQuizQuestionController extends Controller
{
    public function index(PublicPageContent $pageContent): View
    {
        return view('admin.digital-education.quiz.index', [
            'questions' => EducationQuizQuestion::query()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(),
            'managedPageKey' => 'quiz',
            'managedPageDefinition' => config('public-pages.quiz'),
            'managedPageSections' => $pageContent->managementSections('quiz'),
        ]);
    }

    public function create(): View
    {
        return view('admin.digital-education.quiz.form', [
            'question' => new EducationQuizQuestion([
                'is_published' => true,
                'sort_order' => (int) EducationQuizQuestion::query()->max('sort_order') + 1,
            ]),
        ]);
    }

    public function store(Request $request, AuditTrail $auditTrail): RedirectResponse
    {
        $data = $this->validatedData($request);
        $data['is_published'] = $request->boolean('is_published');

        DB::transaction(function () use ($data, $auditTrail): void {
            $question = EducationQuizQuestion::query()->create($data);
            $auditTrail->record('education_quiz_question.created', $question, $this->auditSummary($question));
        });

        return redirect()
            ->route('admin.digital-education.quiz.index')
            ->with('status', 'Soal kuis berhasil ditambahkan.');
    }

    public function edit(EducationQuizQuestion $question): View
    {
        return view('admin.digital-education.quiz.form', compact('question'));
    }

    public function update(Request $request, EducationQuizQuestion $question, AuditTrail $auditTrail): RedirectResponse
    {
        $data = $this->validatedData($request);
        $data['is_published'] = $request->boolean('is_published');

        DB::transaction(function () use ($question, $data, $auditTrail): void {
            $record = EducationQuizQuestion::query()->lockForUpdate()->findOrFail($question->getKey());
            $record->update($data);
            $auditTrail->record('education_quiz_question.updated', $record, $this->auditSummary($record));
        });

        return redirect()
            ->route('admin.digital-education.quiz.index')
            ->with('status', 'Soal kuis berhasil diperbarui.');
    }

    public function destroy(EducationQuizQuestion $question, AuditTrail $auditTrail): RedirectResponse
    {
        DB::transaction(function () use ($question, $auditTrail): void {
            $auditTrail->record('education_quiz_question.deleted', $question, $this->auditSummary($question));
            $question->delete();
        });

        return redirect()
            ->route('admin.digital-education.quiz.index')
            ->with('status', 'Soal kuis berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request): array
    {
        return $request->validate([
            'question' => ['required', 'string', 'max:1000'],
            'option_a' => ['required', 'string', 'max:500'],
            'option_b' => ['required', 'string', 'max:500'],
            'option_c' => ['required', 'string', 'max:500'],
            'correct_option' => ['required', Rule::in(['a', 'b', 'c'])],
            'explanation' => ['required', 'string', 'max:2000'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_published' => ['sometimes', 'boolean'],
        ]);
    }

    /**
     * @return array{id:int, question:string, correct_option:string, is_published:bool}
     */
    private function auditSummary(EducationQuizQuestion $question): array
    {
        return [
            'id' => $question->id,
            'question' => $question->question,
            'correct_option' => $question->correct_option,
            'is_published' => $question->is_published,
        ];
    }
}

<?php

namespace App\Livewire\Forms;

use Livewire\Form;
use App\Models\Question;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule as ValidationRule;

class QuestionForm extends Form
{
    public ?Question $question = null;

    // Relasi wajib
    public $prodi_id = '';
    public $subject_id = '';

    // Isi soal
    public $question_text = '';
    public $question_format = 'A';
    public $explanation = '';

    // Metadata akademik
    public $tik = '';
    public $topic_module = '';
    public $cognitive_level = 'C2';
    public $difficulty_level = 'Md';
    public $indicator = '';

    // Opsi untuk PG
    public $options = [];
    public $correct_option_index = 0;

    /**
     * Aturan validasi.
     */
    public function rules(): array
    {
        return [
            'prodi_id' => 'required|integer|exists:prodis,id',
            'subject_id' => 'required|integer|exists:subjects,id',
            'question_text' => 'required|string|min:10',
            'question_format' => 'required|string|in:A,B,C',
            'explanation' => 'nullable|string',
            'tik' => 'nullable|string|max:255',
            'topic_module' => 'nullable|string|max:255',
            'cognitive_level' => 'nullable|string|in:C1,C2,C3,C4,C5,C6',
            'difficulty_level' => 'nullable|string|in:Md,Sd,Sk',
            'indicator' => 'nullable|string',

            'options' => 'required|array|min:2|max:5',
            'options.*.text' => [
                'required', 'string', 'max:1000',
                function ($attribute, $value, $fail) {
                    if (trim((string) $value) === '') {
                        $fail('Teks pilihan jawaban wajib diisi.');
                    }
                },
            ],
            'correct_option_index' => [
                'required', 'integer', ValidationRule::in(array_keys($this->options)),
                function ($attribute, $value, $fail) {
                    if (!is_int($value) && !is_string($value)) {
                        $fail('Pilih opsi benar yang ada dan berisi teks.');
                        return;
                    }

                    if (!array_key_exists($value, $this->options)
                        || trim((string) ($this->options[$value]['text'] ?? '')) === '') {
                        $fail('Pilih opsi benar yang ada dan berisi teks.');
                    }
                },
            ],
        ];
    }

    public function setQuestion(Question $question): void
    {
        $this->question = $question;
        $this->prodi_id = $question->prodi_id;
        $this->subject_id = $question->subject_id;
        $this->question_text = $question->question_text;
        $this->question_format = $question->question_format;
        $this->explanation = $question->explanation;
        $this->tik = $question->tik;
        $this->topic_module = $question->topic_module;
        $this->cognitive_level = $question->cognitive_level;
        $this->difficulty_level = $question->difficulty_level;
        $this->indicator = $question->indicator;

        $this->options = [];
        $this->correct_option_index = 0;

        if ($question->options->isEmpty()) {
            $this->options = [['text' => ''], ['text' => '']];
        } else {
            foreach ($question->options as $index => $option) {
                $this->options[] = ['text' => $option->option_text];
                if ($option->is_correct) {
                    $this->correct_option_index = $index;
                }
            }
        }
    }

    public function resetForm(): void
    {
        $this->reset();
        $this->question_format  = 'A';
        $this->cognitive_level  = 'C2';
        $this->difficulty_level = 'Md';
        $this->correct_option_index = 0;
    }

    public function store(): void
    {
        $this->validate();

        DB::transaction(function () {
            $question = Question::create(
                Arr::except($this->all(), ['question', 'options', 'correct_option_index'])
                + ['user_id' => auth()->id()]
            );
            $this->syncRelations($question);
        });
    }

    public function update(): void
    {
        $this->validate();

        DB::transaction(function () {
            $this->question = Question::whereKey($this->question->id)->lockForUpdate()->firstOrFail();
            if ($this->question->isUsed()) {
                $this->question->rejectHistoricalChange();
            }

            $this->question->update(Arr::except($this->all(), ['question', 'options', 'correct_option_index']));
            $this->syncRelations($this->question, true);
        });
    }

    protected function syncRelations(Question $question, bool $isUpdate = false): void
    {
        if ($isUpdate) {
            $question->options()->delete();
        }

        foreach ($this->options as $index => $option) {
            if (trim((string) ($option['text'] ?? '')) !== '') {
                $question->options()->create([
                    'option_text' => trim((string) $option['text']),
                    'is_correct'  => $index == $this->correct_option_index,
                ]);
            }
        }
    }
}


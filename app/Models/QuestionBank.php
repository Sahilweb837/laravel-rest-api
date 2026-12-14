<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class QuestionBank extends Model
{
    protected $table = 'question_bank';

    protected $fillable = [
        'course_id',
        'category_id',
        'created_by',
        'type',
        'difficulty',
        'question_text',
        'options_json',
        'correct_answer_json',
        'explanation',
        'marks',
        'tags_json',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'options_json' => 'array',
            'correct_answer_json' => 'array',
            'tags_json' => 'array',
            'marks' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function exams(): BelongsToMany
    {
        return $this->belongsToMany(Exam::class, 'exam_questions', 'question_id', 'exam_id')
            ->withPivot(['marks', 'sort_order'])
            ->withTimestamps();
    }
}

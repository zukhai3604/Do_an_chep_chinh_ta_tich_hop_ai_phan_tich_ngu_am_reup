<?php

namespace App\Http\Controllers;

use App\Models\ClozeExercise;
use Illuminate\Http\Request;
use App\Services\Cloze\ClozeService;

use App\Support\Cloze\ClozeLevel;

class ClozeController extends Controller
{
    public function show(Request $request, $id)
    {
        $exercise = ClozeExercise::with(['audio', 'audioSnapshot', 'blanks'])->findOrFail($id);


        $snapshot = $exercise->audioSnapshot
            ?? $exercise->audio?->resolvedSnapshot();

        $lines = $snapshot?->getCachedLines() ?? collect();


        $renderLevel = ClozeLevel::normalize($request->query('level', ClozeLevel::EASY));

        return view('web.cloze.show', [
            'exercise' => $exercise,
            'lines' => $lines,
            'audioUrl' => $exercise->audio?->audio_url,
            'exerciseTitle' => $exercise->audio?->title ?? 'Bài tập Cloze',
            'renderLevel' => $renderLevel,
        ]);
    }


    public function submit(Request $request, $id)
    {
        if (!auth()->check()) {
            abort(401, 'Vui lòng đăng nhập để nộp bài.');
        }

        $exercise = ClozeExercise::with(['audio', 'audioSnapshot', 'blanks'])->findOrFail($id);
        $answers = $request->input('answers', []);


        $flatAnswers = [];
        $sortedKeys = collect($answers)->keys()->sort()->values();
        foreach ($sortedKeys as $idx => $key) {
            $flatAnswers[$idx] = $answers[$key] ?? '';
        }

        $result = app(ClozeService::class)->complete(
            auth()->id(),
            $exercise->id,
            $flatAnswers
        );

        $snapshot = $exercise->audioSnapshot
            ?? $exercise->audio?->resolvedSnapshot();

        $lines = $snapshot?->getCachedLines() ?? collect();


        $renderLevel = ClozeLevel::normalize($request->input('render_level', ClozeLevel::EASY));

        return view('web.cloze.show', [
            'exercise' => $exercise,
            'lines' => $lines,
            'audioUrl' => $exercise->audio?->audio_url,
            'exerciseTitle' => $exercise->audio?->title ?? 'Bài tập Cloze',
            'submitted' => true,
            'score' => $result['accuracy'] ?? 0,
            'totalBlanks' => $exercise->blanks->count(),
            'wrong_indexes' => $result['wrong_indexes'] ?? [],
            'answers' => $answers,
            'renderLevel' => $renderLevel,
        ]);
    }
}

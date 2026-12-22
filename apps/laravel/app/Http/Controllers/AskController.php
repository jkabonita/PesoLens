<?php

namespace App\Http\Controllers;

use App\Services\PublicAnswers;
use Illuminate\Http\Request;

class AskController extends Controller
{
    public function __invoke(Request $request, PublicAnswers $answers)
    {
        $input = $request->validate(['question' => 'required|string|min:2|max:180']);

        return response()->json($answers->answer($input['question']))->header('Cache-Control', 'no-store');
    }
}

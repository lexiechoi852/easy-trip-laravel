<?php

namespace App\Http\Controllers;

use App\Models\AttractionDraft;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AttractionDraftController extends Controller
{
    private const STATUSES = ['pending', 'published', 'rejected'];

    public function index(Request $request)
    {
        $status = in_array($request->query('status'), self::STATUSES) ? $request->query('status') : 'pending';
        $drafts = AttractionDraft::with('attraction')->where('status', $status)
            ->orderByDesc('languages')->orderBy('name')->get();

        return view('drafts.index', [
            'status' => $status,
            'kind' => $request->query('kind'),
            'kinds' => $drafts->countBy('kind')->sortKeys(),
            'drafts' => $request->query('kind') ? $drafts->where('kind', $request->query('kind')) : $drafts,
            'counts' => AttractionDraft::toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    /** Publishes or rejects a draft, or undoes that. Answers with its new card. */
    public function update(Request $request, AttractionDraft $draft)
    {
        $status = $request->validate(['status' => ['required', Rule::in(self::STATUSES)]])['status'];

        $problem = match ($status) {
            'published' => $draft->publish(),
            'rejected' => $draft->reject(),
            'pending' => $draft->undo(),
        };

        return response()->view('drafts.card', ['draft' => $draft->refresh(), 'problem' => $problem], $problem ? 422 : 200);
    }
}

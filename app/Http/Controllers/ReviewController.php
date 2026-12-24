<?php

namespace App\Http\Controllers;

use App\Models\Clip;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReviewController extends Controller
{
    public function index(Request $request): View
    {
        return view('review', [
            'clips' => Clip::whereNull('removed_at')->with('stream')->where('decision', 'pending')->when($request->integer('stream'), fn ($query, $stream) => $query->where('stream_id', $stream))->orderBy('id')->simplePaginate(30),
        ]);
    }

    public function queue(Request $request): View
    {
        $decision = $request->boolean('rejected') ? 'rejected' : 'approved';

        return view('queue', [
            'decision' => $decision,
            'clips' => Clip::whereNull('removed_at')->with('stream')->where('decision', $decision)->orderBy('updated_at', $decision === 'approved' ? 'asc' : 'desc')->orderBy('id')->paginate(12)->withQueryString(),
        ]);
    }

    public function decide(Request $request, Clip $clip): Response | RedirectResponse
    {
        $data = $request->validate([
            'from' => 'required|in:pending,approved,rejected',
            'decision' => 'required|in:pending,approved,rejected',
        ]);
        abort_if($data['decision'] === 'approved' && $clip->alreadyCovered(), 409);
        abort_if(($data['from'] === 'pending') === ($data['decision'] === 'pending'), 422);
        abort_unless(Clip::whereNull('removed_at')->whereKey($clip->id)->where('decision', $data['from'])->update(['decision' => $data['decision']]), 409);

        return $request->expectsJson() ? response()->noContent() : back()->with('status', 'Returned to review.');
    }

    public function title(Request $request, Clip $clip): Response | RedirectResponse
    {
        $clip->title = $request->validate(['title' => 'required|string|max:100'])['title'];
        abort_unless(Clip::whereNull('removed_at')->whereKey($clip->id)->whereIn('decision', ['approved', 'pending', 'rejected'])->toBase()->update(['title' => $clip->title]), 409);

        return $request->expectsJson() ? response()->noContent() : back()->with('status', 'Title saved.');
    }

    public function download(Clip $clip): BinaryFileResponse
    {
        return response()->download(Storage::disk('local')->path($clip->path()), "clipton-{$clip->id}.mp4");
    }
}

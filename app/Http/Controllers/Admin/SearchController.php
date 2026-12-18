<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SearchRequest;
use App\Services\GlobalSearch;
use App\View\Presenters\SearchResultsPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

/** Top-bar search ni admin: live suggestions (JSON) at full results page. Hindi nire-record ang searches. */
class SearchController extends Controller
{
    /** JSON ng suggestions habang nagta-type. */
    public function suggest(SearchRequest $request, GlobalSearch $search): JsonResponse
    {
        $term = $request->term();
        $presenter = new SearchResultsPresenter($term);
        $groups = mb_strlen($term) < GlobalSearch::MIN_LENGTH ? ['requests' => [], 'residents' => [], 'pages' => []] : $search->suggestions($term);

        return response()->json($presenter->suggestions($groups))->header('Cache-Control', 'private, no-store');
    }

    /** Full results page. */
    public function index(SearchRequest $request, GlobalSearch $search): View
    {
        $term = $request->term();
        $searched = mb_strlen($term) >= GlobalSearch::MIN_LENGTH;
        $presenter = new SearchResultsPresenter($term);
        $results = $searched ? $search->results($term) : null;
        if ($results !== null) {
            $results['requests']->through(fn ($reservation) => [...$presenter->request($reservation), 'status' => $reservation->status]);
            $results['residents']->through($presenter->resident(...));
            $results['pages'] = array_map($presenter->page(...), $results['pages']);
        }

        return view('admin.search.index', [
            'roleLabel' => 'Admin', 'navigation' => config('navigation.admin'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => 'Search', 'pageHeading' => 'Search', 'pageSection' => 'Daily work',
            'term' => $term, 'searched' => $searched, 'results' => $results,
            'quickLinks' => $search->quickLinks()->map($presenter->page(...)),
        ]);
    }
}

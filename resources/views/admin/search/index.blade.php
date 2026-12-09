@extends('layouts.authenticated')
@section('dashboard')
{{-- Full search results (06G): the same three groups as the top-bar suggestions, requests and residents paged
     separately. Data: GlobalSearch results formatted by SearchResultsPresenter ($results) and quick links. --}}
<div class="report-page gs-page">
    <header class="rp-hero" aria-labelledby="search-heading" data-reveal>
        <div class="rp-hero-text">
            <p class="rp-eyebrow"><x-app-icon name="search"/>Search</p>
            <h2 class="rp-title" id="search-heading">@if($searched)Results for “{{ $term }}”@else Search requests, residents and pages @endif</h2>
            <p class="rp-explain">Request numbers (#12), QR ticket numbers, resident names, emails, contact numbers, services and page names. Tip: press Ctrl+K or / anywhere to search.</p>
        </div>
    </header>

    <form class="ui-card gs-page-form" method="GET" action="{{ route('admin.search.index') }}" role="search" data-reveal>
        <label class="form-label" for="gs-page-q">Search</label>
        <div class="gs-page-row">
            <input class="form-control" id="gs-page-q" name="q" type="search" maxlength="100" value="{{ $term }}" placeholder="Name, request #, service or page" autocomplete="off">
            <button class="btn btn-primary" type="submit"><x-app-icon name="search"/>Search</button>
        </div>
    </form>

    @if(! $searched)
        <x-ui.card title="Quick links" subtitle="Type at least 2 characters to search." data-reveal>
            <ul class="gs-quick">
                @foreach($quickLinks as $link)
                    <li><a href="{{ $link['url'] }}"><x-app-icon :name="$link['icon']"/>{{ $link['title'] }}</a></li>
                @endforeach
            </ul>
        </x-ui.card>
    @elseif($results['requests']->isEmpty() && $results['residents']->isEmpty() && $results['pages'] === [])
        <x-ui.card :padded="false" data-reveal>
            <x-ui.empty-state title="No matches" illustration="inbox"><p>Check the spelling, try part of a name, or a request number such as #12.</p></x-ui.empty-state>
        </x-ui.card>
    @else
        <div class="gs-results">
            <x-ui.card title="Requests" :subtitle="number_format($results['requests']->total()).' found'" :padded="false" data-reveal>
                @if($results['requests']->isEmpty())
                    <p class="gs-none">No requests match.</p>
                @else
                    <ul class="gs-list">
                        @foreach($results['requests'] as $item)
                            <li><a class="gs-result" href="{{ $item['url'] }}"><span class="gs-result-icon" aria-hidden="true"><x-app-icon name="document"/></span><span class="gs-result-text"><b>{{ $item['title'] }}</b><span>{{ $item['meta'] }}</span></span><x-ui.status-badge :status="$item['status']"/></a></li>
                        @endforeach
                    </ul>
                    <div class="report-pagination">{{ $results['requests']->links('pagination.civic') }}</div>
                @endif
            </x-ui.card>
            <x-ui.card title="Residents" :subtitle="number_format($results['residents']->total()).' found'" :padded="false" data-reveal>
                @if($results['residents']->isEmpty())
                    <p class="gs-none">No residents match.</p>
                @else
                    <ul class="gs-list">
                        @foreach($results['residents'] as $item)
                            <li><a class="gs-result" href="{{ $item['url'] }}"><span class="gs-result-icon" aria-hidden="true"><x-app-icon name="users"/></span><span class="gs-result-text"><b>{{ $item['title'] }}</b><span>{{ $item['meta'] }}</span></span><span class="ui-badge {{ $item['badge']['tone'] }}">{{ $item['badge']['label'] }}</span></a></li>
                        @endforeach
                    </ul>
                    <div class="report-pagination">{{ $results['residents']->links('pagination.civic') }}</div>
                @endif
            </x-ui.card>
            @if($results['pages'] !== [])
                <x-ui.card title="Pages & actions" :padded="false" data-reveal>
                    <ul class="gs-list">
                        @foreach($results['pages'] as $item)
                            <li><a class="gs-result" href="{{ $item['url'] }}"><span class="gs-result-icon" aria-hidden="true"><x-app-icon :name="$item['icon']"/></span><span class="gs-result-text"><b>{{ $item['title'] }}</b><span>{{ $item['meta'] }}</span></span></a></li>
                        @endforeach
                    </ul>
                </x-ui.card>
            @endif
        </div>
    @endif
</div>
@endsection

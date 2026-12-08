{{-- Three or four KPI cards from ReportPagePresenter::kpis(); the tone colours only the icon, the words say it all. --}}
<section @class(['ui-stats', 'rp-kpis', 'is-3' => count($page->kpis()) === 3]) aria-label="Summary for {{ $page->range() }}" data-reveal-group>
    @foreach($page->kpis() as $kpi)
        <x-ui.stat :class="$kpi['tone'] ? 'tone-'.$kpi['tone'] : null" :label="$kpi['label']" :value="$kpi['value']" :formatted="$kpi['formatted']" :prefix="$kpi['prefix']" :decimals="$kpi['decimals']" :icon="$kpi['icon']" :note="$kpi['note']" data-reveal/>
    @endforeach
</section>

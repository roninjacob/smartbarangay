{{--
    Tatlo o apat na KPI cards galing sa ReportPagePresenter::kpis(); icon lang ang may kulay, nasa salita ang
    lahat.
--}}
<section @class(['ui-stats', 'rp-kpis', 'is-3' => count($page->kpis()) === 3]) aria-label="Summary for {{ $page->range() }}" data-reveal-group>
    @foreach($page->kpis() as $kpi)
        <x-ui.stat :class="$kpi['tone'] ? 'tone-'.$kpi['tone'] : null" :label="$kpi['label']" :value="$kpi['value']" :formatted="$kpi['formatted']" :prefix="$kpi['prefix']" :decimals="$kpi['decimals']" :icon="$kpi['icon']" :note="$kpi['note']" data-reveal/>
    @endforeach
</section>

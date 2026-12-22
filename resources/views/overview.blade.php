<div class="row split"><h1>Overview</h1><span class="report-date"><i class="fa-regular fa-calendar"></i> {{ now('Asia/Karachi')->format('D, d M Y') }}</span></div>
<div class="stat-grid">
@foreach([['Customers',$total,'users',number_format($active).' active accounts','customers'],['Paid members',$paid,'gem',number_format($basic).' on Basic','customers'],['Monthly revenue',$revenue,'wallet','PKR · '.now()->format('F Y'),'payments?status=paid'],['Awaiting review',$pending->total(),'clock','Payment requests','payments']] as [$label,$count,$icon,$hint,$path])
<a class="stat" href="/admin/{{ $path }}"><div>{{ $label }}<i class="fa-solid fa-{{ $icon }}"></i></div><strong>{{ number_format($count) }}</strong><span>{{ $hint }}</span></a>
@endforeach</div>
<div class="overview-grid">
<section class="chart-card"><div class="row split"><h2>New customers</h2><span>7 days · UTC</span></div>
<div class="signup-bars">@foreach($week as $day=>$value)
<div><b>{{ $value }}</b><i style="height:{{ max(3,round(96*$value/max(1,$week->max()))) }}px"></i>{{ $day }}</div>
@endforeach</div></section>
<section class="chart-card"><div class="row split"><h2>Studio usage</h2><span>Today · PKT</span></div>
@foreach([['film','Videos processed',$today->videos],['download','Downloads',$today->downloads]] as [$icon,$label,$count])
<div class="usage-line"><i class="fa-solid fa-{{ $icon }}"></i>{{ $label }}<b>{{ number_format($count??0) }}</b></div>
@endforeach
</section></div>
<div class="row split section-title"><h2>Payment queue</h2><a class="more" href="/admin/payments">View all →</a></div>
@include('payment-table')

@props(['limit'=>0])
@unless($limit)
<div class="filters"><input id="project-query" type="search" placeholder="Search saved projects" aria-label="Search saved projects">
<select id="project-sort" aria-label="Sort projects"><option value="new">Newest first</option><option value="old">Oldest first</option><option value="title">Title A–Z</option></select>
<select id="project-size" aria-label="Projects per page"><option value="10">10 rows</option><option value="25">25 rows</option><option value="50">50 rows</option></select></div>
@endunless
<div id="local-history" data-limit="{{ $limit }}"><p>Reading projects from this browser…</p></div>
<noscript>Enable JavaScript to view projects stored on this device.</noscript>

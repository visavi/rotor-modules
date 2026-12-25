<link rel="stylesheet" href="{{ asset('assets/modules/newyears/css/new-year.css') }}?v={{ $version }}">
<script type="application/json" id="js-new-year-config">{!! json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
<script src="{{ asset('assets/modules/newyears/js/new-year.js') }}?v={{ $version }}" defer></script>

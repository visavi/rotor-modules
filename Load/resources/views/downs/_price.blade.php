@if ($down->isPaid())
    <span class="badge text-bg-warning"><i class="fa fa-coins"></i> {{ plural($down->price, setting('moneyname')) }}</span>
@endif

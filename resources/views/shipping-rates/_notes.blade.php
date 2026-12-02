{{-- The agreed "important information" points. The wording lives in config/shipping_rates.php. --}}
<div class="card">
    <div class="card-header"><h3 class="card-title"><i class="fas fa-circle-info mr-1 text-primary"></i> Important information</h3></div>
    <div class="card-body pb-2">
        <ol class="pl-3 mb-0 sr-notes">
            @foreach(config('shipping_rates.notes') as $note)
                <li class="mb-2">{{ $note }}</li>
            @endforeach
        </ol>
    </div>
</div>

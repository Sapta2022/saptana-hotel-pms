<form class="searchbar" method="get" action="{{ route('rooms') }}">
    <div><label>Check-in</label><input type="date" name="check_in" min="{{ today()->toDateString() }}" value="{{ ($from ?? today()->addDay())->toDateString() }}" required></div>
    <div><label>Check-out</label><input type="date" name="check_out" min="{{ today()->addDay()->toDateString() }}" value="{{ ($to ?? today()->addDays(2))->toDateString() }}" required></div>
    <div><label>Adults</label><input type="number" name="adults" min="1" max="10" value="{{ $adults ?? 2 }}"></div>
    <div><label>Children</label><input type="number" name="children" min="0" max="10" value="{{ request('children', 0) }}"></div>
    <button class="btn alt" type="submit">Check availability</button>
</form>

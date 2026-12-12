<form method="POST" enctype="multipart/form-data" action="{{ route('app.fuel.items.save',$item?->id ? ['id'=>$item->id] : []) }}" class="mt-4 space-y-3">
    @csrf
    @php
        $formKey = $item?->id ? (string)$item->id : 'new';
        $restore = (string)old('_fuel_form') === $formKey;
        $field = fn($key,$default=null) => $restore ? old($key,$default) : $default;
    @endphp
    <input type="hidden" name="_fuel_form" value="{{ $formKey }}">
    <div class="grid sm:grid-cols-2 gap-3">
        <label class="text-sm">Food name<input name="name" required maxlength="120" value="{{ $field('name', $item?->name) }}" class="block w-full rounded-lg bg-canvas border border-line p-3 mt-1"></label>
        <label class="text-sm">Category<input name="category" required maxlength="60" value="{{ $field('category', $item?->category) }}" class="block w-full rounded-lg bg-canvas border border-line p-3 mt-1"></label>
        <label class="text-sm">Price (₹)<input type="number" name="price" min="1" max="10000" step=".01" required value="{{ $field('price',$item ? number_format($item->price_paise/100,2,'.','') : '') }}" class="block w-full rounded-lg bg-canvas border border-line p-3 mt-1"></label>
        <label class="text-sm">Available servings<input type="number" name="stock" required min="0" max="100000" value="{{ $field('stock',$item?->stock ?? 0) }}" class="block w-full rounded-lg bg-canvas border border-line p-3 mt-1"></label>
        <label class="text-sm">Dietary type<select name="dietary_type" required class="block w-full rounded-lg bg-canvas border border-line p-3 mt-1">@foreach(['veg'=>'Vegetarian','egg'=>'Egg','non_veg'=>'Non-vegetarian'] as $k=>$v)<option value="{{ $k }}" @selected($field('dietary_type',$item?->dietary_type)===$k)>{{ $v }}</option>@endforeach</select></label>
        <label class="text-sm">Allergens<input name="allergens" maxlength="255" value="{{ $field('allergens', $item?->allergens) }}" class="block w-full rounded-lg bg-canvas border border-line p-3 mt-1"></label>
        <label class="text-sm">Portion description (required)<input name="portion_label" required maxlength="120" placeholder="e.g. 1 bowl or 2 boiled eggs" value="{{ $field('portion_label', $item?->portion_label) }}" class="block w-full rounded-lg bg-canvas border border-line p-3 mt-1"></label>
        <label class="text-sm">Total food weight per serving (g)<input type="number" name="serving_weight" min="1" max="5000" step=".01" value="{{ $field('serving_weight', $item?->serving_weight) }}" class="block w-full rounded-lg bg-canvas border border-line p-3 mt-1"></label>
        <div class="sm:col-span-2 rounded-lg border border-line p-3 text-sm text-fg-muted"><strong>Nutrition per serving</strong><p>Enter actual recipe nutrition, not the weight of the food. For example, 100 g of salad does not mean 100 g of protein. Leave unknown values blank.</p></div>
        <label class="text-sm">Calories (kcal, optional)<input type="number" name="calories" min="0" max="5000" value="{{ $field('calories', $item?->calories) }}" class="block w-full rounded-lg bg-canvas border border-line p-3 mt-1"></label>
        <label class="text-sm">Actual protein per serving (g)<input type="number" name="protein" min="0" max="500" step=".01" value="{{ $field('protein', $item?->protein) }}" class="block w-full rounded-lg bg-canvas border border-line p-3 mt-1"></label>
        @foreach(['carbs'=>'Carbohydrates','fat'=>'Fat','fiber'=>'Fiber'] as $key=>$label)
        <label class="text-sm">{{ $label }} per serving (g)<input type="number" name="{{ $key }}" min="0" max="5000" step=".01" value="{{ $field($key,$item?->$key) }}" class="block w-full rounded-lg bg-canvas border border-line p-3 mt-1"></label>
        @endforeach
    </div>
    <label class="flex gap-2 items-start text-sm"><input type="hidden" name="nutrition_verified" value="0"><input type="checkbox" name="nutrition_verified" value="1" @checked($field('nutrition_verified',$item?->nutrition_verified ?? false))> I have checked these nutrition estimates per serving. Show them to members.</label>
    <p class="text-xs text-fg-muted">Include known allergens, including peanuts, in the allergen field.</p>
    <label class="block text-sm">Description / ingredients<textarea name="description" required maxlength="2000" class="block w-full rounded-lg bg-canvas border border-line p-3 mt-1">{{ $field('description', $item?->description) }}</textarea></label>
    <label class="block text-sm">Food photo (JPEG, PNG or WebP, max 4 MB)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="block w-full text-sm mt-2"></label>
    <label class="flex gap-2 items-center"><input type="hidden" name="available" value="0"><input type="checkbox" name="available" value="1" @checked($field('available',$item?->available ?? true))> Available for ordering</label>
    <button class="rounded-lg bg-accent text-accent-on font-semibold px-5 py-3">Save item</button>
</form>

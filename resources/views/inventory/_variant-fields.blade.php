@php($v = $variant ?? null)
<x-field name="label" label="Variant (size, class or colour)" :value="$v?->label" placeholder="Standard" />
<x-select name="school_class_id" label="Only for class (optional)" :options="$classes" :value="$v?->school_class_id" placeholder="Any class" />
<x-field name="sku" label="SKU (optional)" :value="$v?->sku" />
<x-field name="unit_cost" label="Unit cost (₦)" type="number" step="0.01" min="0" :value="$v ? $v->unit_cost_kobo / 100 : null" required />
<x-field name="price" label="Selling price (₦)" type="number" step="0.01" min="0" :value="$v ? $v->price_kobo / 100 : null" required />
<x-field name="reorder_level" label="Reorder level" type="number" min="0" :value="$v?->reorder_level ?? 0" />
<x-field name="location" label="Location (shelf)" :value="$v?->location" />
@unless ($v)<x-field name="opening_stock" label="Opening stock" type="number" min="0" value="0" help="Counted on the shelf today." />@endunless

<x-select name="admin_it_pic" label="IT PIC">
    <option value="">—</option>
    @foreach($users as $user)
        <option value="{{ $user->id }}" {{ (string) old('admin_it_pic') === (string) $user->id ? 'selected' : '' }}>{{ $user->name }}</option>
    @endforeach
</x-select>
<x-input name="vendor" label="Vendor" :value="old('vendor')" />
<x-input type="number" name="purchase_year" id="purchase_year" label="Purchase Year *" required :value="old('purchase_year')" min="1900" max="{{ date('Y') + 2 }}" />
<x-input type="number" name="purchase_price" label="Purchase Price" :value="old('purchase_price')" min="0" step="0.01" />
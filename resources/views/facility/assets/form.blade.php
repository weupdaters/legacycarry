@extends($layout)

@section('title', $isEdit ? 'Edit Asset' : 'Register New Asset')

@section('content')
<div class="container-fluid">
  @include('facility.partials.alerts-and-nav', [
    'pageTitle' => $isEdit ? 'Edit Asset: ' . $asset->name : 'Register New Asset',
    'pageSubtitle' => 'Asset QR code and unique tracking token are generated automatically.',
    'hideSocietyFilter' => true,
  ])

  <div class="card border-0 shadow-sm">
    <div class="card-body p-4">
      <form method="POST"
            action="{{ $isEdit ? route($routePrefix . '.assets.update', $asset->id) : route($routePrefix . '.assets.store') }}"
            enctype="multipart/form-data">
        @csrf
        @if($isEdit) @method('PUT') @endif

        <div class="row g-3">
          @if(!$isEdit && $isSuperAdmin)
            <div class="col-md-4">
              <label class="form-label small fw-semibold">Society <span class="text-danger">*</span></label>
              <select name="society_id" class="form-select" required>
                <option value="">-- Select Society --</option>
                @foreach($societies as $soc)
                  <option value="{{ $soc->id }}" {{ (int)old('society_id', $societyId) === (int)$soc->id ? 'selected' : '' }}>{{ $soc->name }}</option>
                @endforeach
              </select>
            </div>
          @endif

          <div class="col-md-4">
            <label class="form-label small fw-semibold">Asset Name <span class="text-danger">*</span></label>
            <input type="text" name="name" class="form-control" value="{{ old('name', $asset->name) }}" placeholder="e.g. Tower A Passenger Lift #1" required>
          </div>

          <div class="col-md-4">
            <label class="form-label small fw-semibold">Category <span class="text-danger">*</span></label>
            <select name="category" class="form-select" required>
              @foreach($categories as $k => $v)
                <option value="{{ $k }}" {{ old('category', $asset->category) == $k ? 'selected' : '' }}>{{ $v }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-md-4">
            <label class="form-label small fw-semibold">Building / Zone</label>
            <select name="building_id" id="assetBuildingSelect" class="form-select">
              <option value="">-- Select Building --</option>
              @foreach($buildings as $bld)
                <option value="{{ $bld->id }}" {{ old('building_id', $asset->building_id) == $bld->id ? 'selected' : '' }}>{{ $bld->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-md-4">
            <label class="form-label small fw-semibold">Floor / Common Area</label>
            <select name="location_id" id="assetLocationSelect" class="form-select">
              <option value="">-- Select Area --</option>
              @foreach($buildings as $bld)
                @foreach($bld->locations as $loc)
                  <option value="{{ $loc->id }}" data-building="{{ $bld->id }}" {{ old('location_id', $asset->location_id) == $loc->id ? 'selected' : '' }}>
                    {{ $bld->name }} - {{ $loc->name }}
                  </option>
                @endforeach
              @endforeach
            </select>
          </div>

          <div class="col-md-4">
            <label class="form-label small fw-semibold">Status <span class="text-danger">*</span></label>
            <select name="status" class="form-select" required>
              @foreach($statuses as $k => $v)
                <option value="{{ $k }}" {{ old('status', $asset->status) == $k ? 'selected' : '' }}>{{ $v }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-md-4">
            <label class="form-label small fw-semibold">Brand / Make</label>
            <input type="text" name="brand" class="form-control" value="{{ old('brand', $asset->brand) }}" placeholder="e.g. Otis, Kirloskar, Cummins">
          </div>

          <div class="col-md-4">
            <label class="form-label small fw-semibold">Model Number</label>
            <input type="text" name="model_number" class="form-control" value="{{ old('model_number', $asset->model_number) }}">
          </div>

          <div class="col-md-4">
            <label class="form-label small fw-semibold">Serial Number</label>
            <input type="text" name="serial_number" class="form-control" value="{{ old('serial_number', $asset->serial_number) }}">
          </div>

          <div class="col-md-3">
            <label class="form-label small fw-semibold">Purchase Date</label>
            <input type="date" name="purchase_date" class="form-control" value="{{ old('purchase_date', optional($asset->purchase_date)->format('Y-m-d')) }}">
          </div>

          <div class="col-md-3">
            <label class="form-label small fw-semibold">Purchase Cost (₹)</label>
            <input type="number" step="0.01" name="purchase_cost" class="form-control" value="{{ old('purchase_cost', $asset->purchase_cost) }}">
          </div>

          <div class="col-md-3">
            <label class="form-label small fw-semibold">Warranty Expiry</label>
            <input type="date" name="warranty_expiry" class="form-control" value="{{ old('warranty_expiry', optional($asset->warranty_expiry)->format('Y-m-d')) }}">
          </div>

          @if(!$isEdit)
            <div class="col-md-3">
              <label class="form-label small fw-semibold">Custom Asset Code (Optional)</label>
              <input type="text" name="asset_code" class="form-control" value="{{ old('asset_code') }}" placeholder="Auto-generated if blank">
            </div>
          @endif

          <div class="col-12 mt-4">
            <h6 class="fw-bold border-bottom pb-2">AMC / Vendor Contract Details</h6>
          </div>

          <div class="col-md-4">
            <label class="form-label small fw-semibold">AMC Vendor Name</label>
            <input type="text" name="amc_vendor_name" class="form-control" value="{{ old('amc_vendor_name', $asset->amc_vendor_name) }}">
          </div>

          <div class="col-md-4">
            <label class="form-label small fw-semibold">AMC Vendor Phone</label>
            <input type="text" name="amc_vendor_phone" class="form-control" value="{{ old('amc_vendor_phone', $asset->amc_vendor_phone) }}">
          </div>

          <div class="col-md-4">
            <label class="form-label small fw-semibold">AMC Vendor Email</label>
            <input type="email" name="amc_vendor_email" class="form-control" value="{{ old('amc_vendor_email', $asset->amc_vendor_email) }}">
          </div>

          <div class="col-md-3">
            <label class="form-label small fw-semibold">AMC Start Date</label>
            <input type="date" name="amc_start_date" class="form-control" value="{{ old('amc_start_date', optional($asset->amc_start_date)->format('Y-m-d')) }}">
          </div>

          <div class="col-md-3">
            <label class="form-label small fw-semibold">AMC End Date</label>
            <input type="date" name="amc_end_date" class="form-control" value="{{ old('amc_end_date', optional($asset->amc_end_date)->format('Y-m-d')) }}">
          </div>

          <div class="col-md-3">
            <label class="form-label small fw-semibold">Asset Photo</label>
            <input type="file" name="photo" class="form-control" accept="image/*">
          </div>

          <div class="col-md-3">
            <label class="form-label small fw-semibold">Invoice / AMC Doc</label>
            <input type="file" name="invoice" class="form-control" accept="application/pdf,image/*">
          </div>

          <div class="col-12">
            <label class="form-label small fw-semibold">Notes</label>
            <textarea name="notes" rows="3" class="form-control">{{ old('notes', $asset->notes) }}</textarea>
          </div>
        </div>

        <div class="d-flex justify-content-end gap-2 mt-4">
          <a href="{{ route($routePrefix . '.assets.index') }}" class="btn btn-light">Cancel</a>
          <button type="submit" class="btn btn-primary">{{ $isEdit ? 'Update Asset' : 'Register Asset & Generate QR' }}</button>
        </div>
      </form>
    </div>
  </div>
</div>
@endsection

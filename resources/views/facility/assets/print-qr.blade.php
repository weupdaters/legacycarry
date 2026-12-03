<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Asset QR Sticker Print Sheet</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    @media print {
      .no-print { display: none !important; }
      body { background: #fff !important; }
      .qr-card { break-inside: avoid; page-break-inside: avoid; }
    }
    .qr-card {
      border: 1.5px dashed #cbd5e1;
      border-radius: 10px;
      padding: 14px;
      text-align: center;
      background: #fff;
      height: 100%;
    }
  </style>
</head>
<body class="bg-light p-4">
  <div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4 no-print">
      <div>
        <h4 class="fw-bold mb-0">Printable Asset QR Stickers</h4>
        <small class="text-muted">{{ $assets->count() }} asset sticker(s) ready for A4 sticker sheet</small>
      </div>
      <div class="d-flex gap-2">
        <button onclick="window.print()" class="btn btn-primary"><i class="bi bi-printer"></i> Print Stickers</button>
        <button onclick="window.close()" class="btn btn-outline-secondary">Close</button>
      </div>
    </div>

    <div class="row g-3">
      @forelse($assets as $asset)
        <div class="col-4 col-md-4">
          <div class="qr-card">
            <div class="small fw-bold text-uppercase text-primary mb-1">{{ $asset->society?->name ?? 'Legacy Carry Facility' }}</div>
            <img src="{{ $qrDataUris[$asset->id] }}" alt="QR" style="width: 145px; height: 145px;" class="my-1">
            <div class="fw-bold mt-1">{{ $asset->name }}</div>
            <div class="small text-dark fw-semibold">{{ $asset->asset_code }}</div>
            <div class="small text-muted">
              {{ $asset->building?->name ?? 'General' }}@if($asset->location) • {{ $asset->location->name }}@endif
            </div>
            <div class="mt-1" style="font-size: 10px; color: #64748b;">Scan with Legacy Carry Staff App</div>
          </div>
        </div>
      @empty
        <div class="col-12 text-center py-5 text-muted">No assets found to print.</div>
      @endforelse
    </div>
  </div>
</body>
</html>

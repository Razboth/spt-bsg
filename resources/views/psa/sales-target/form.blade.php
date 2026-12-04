<div class="card">
    <form method="POST" id="form-edit" action="{{ route(Str::replace('/', '.', $menu_path).'.store') }}">
        @csrf
        <x-form.modal-header title="Edit Data Target"/>
        <div class="separator mt-2 mb-5 d-flex"></div>
        <div class="card-body pt-0">
            <input type="hidden" name="type" value="{{ $menu_path == 'psa/sales-target-account' ? '1' : '2' }}"/>
            <input type="hidden" name="unit_id" value="{{ $unit->id ?? '' }}"/>
            <input type="hidden" name="period_id" value="{{ $period->id ?? '' }}"/>
            <input type="hidden" name="product_id" value="{{ $product->id ?? '' }}"/>
            <x-form.input label="Periode" :value="$period->name ?? ''" readonly class="bg-gray-100"/>
            <div class="row">
                <div class="col-md-6">
                    <x-form.input label="Unit Kerja" :value="$unit->name ?? ''" readonly class="bg-gray-100"/>
                </div>
                <div class="col-md-6">
                    <x-form.input label="Produk" :value="$product->name ?? ''" readonly class="bg-gray-100"/>
                </div>
            </div>
            <div class="separator mt-2 mb-5 d-flex"></div>
            <div class="row">
                <div class="col-md-6">
                    <x-form.input label="Target Per Tahun" name="total" :value="$target->total ?? 0" currency/>
                </div>
                <div class="col-md-6">
                    <x-form.input label="Target Per Bulan" name="total_per_month" :value="!empty($target->total) ? $target->total / 12 : 0" currency readonly class="bg-gray-100"/>
                </div>
            </div>
            <div class="separator mt-2 mb-5 d-flex"></div>
            <div class="row">
                @for ($i = 1; $i <= 12; $i++)
                    @php
                        $monthKey = str_pad($i, 2, '0', STR_PAD_LEFT);
                        $monthName = numToMonth($monthKey);
                        $field = 'total_' . $monthKey;
                        $detail = $target?->details->where('month', $monthKey)->first();
                    @endphp

                    @if ($i % 3 == 1)
                        <div class="row">
                            @endif

                            <div class="col-md-4">
                                <x-form.input label="{{ $monthName }}" name="amount[{{ $monthKey }}]" :value="$detail->amount ?? 0" currency/>
                            </div>

                            @if ($i % 3 == 0 || $i == 12)
                        </div>
                    @endif
                @endfor
            </div>
            <div class="separator mt-2 mb-5 d-flex"></div>
            @php
                $recipients = $managers->map(fn ($agent) => ['agent' => $agent, 'role' => 'Manager'])
                    ->concat($sales->map(fn ($agent) => ['agent' => $agent, 'role' => 'Sales']))
                    ->values();
            @endphp
            <div class="accordion" id="target-recipients">
                <div class="accordion-item">
                    <h2 class="accordion-header" id="target-recipients-header">
                        <button class="accordion-button fs-5 fw-semibold" type="button" data-bs-toggle="collapse"
                                data-bs-target="#target-recipients-body" aria-expanded="true"
                                aria-controls="target-recipients-body">
                            Pembagian Target ke Pegawai
                            <span class="badge badge-light-primary ms-3">{{ $managers->count() }} Manager</span>
                            <span class="badge badge-light-success ms-2">{{ $sales->count() }} Sales</span>
                        </button>
                    </h2>
                    <div id="target-recipients-body" class="accordion-collapse collapse show"
                         aria-labelledby="target-recipients-header">
                        <div class="accordion-body">
                            @if ($sales->isEmpty())
                                <div class="alert alert-warning mb-0">
                                    @if ($type == '1')
                                        Tidak ada sales aktif di unit kerja ini yang jabatannya memiliki produk ini
                                        di Setting Produk Jabatan, target tidak bisa disimpan.
                                    @else
                                        Tidak ada sales aktif di unit kerja ini, target tidak bisa disimpan.
                                    @endif
                                </div>
                            @else
                                <div class="text-muted fs-7 mb-3">
                                    Tiap manager / ast. manager mendapat {{ $managerSharePercent }}% dari target,
                                    sisanya dibagi rata ke sales. Target pegawai akan ditimpa saat disimpan.
                                    @if ($type == '1')
                                        Hanya pegawai yang jabatannya memiliki produk ini di Setting Produk Jabatan.
                                    @endif
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-row-bordered table-sm align-middle gy-2 mb-0">
                                        <thead>
                                        <tr class="fw-bold text-muted">
                                            <th class="w-25px">No</th>
                                            <th>Nama</th>
                                            <th>NIP</th>
                                            <th>Jabatan</th>
                                            <th>Peran</th>
                                            <th class="text-end">Target Per Tahun</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @foreach ($recipients as $index => $recipient)
                                            <tr>
                                                <td>{{ $index + 1 }}</td>
                                                <td>{{ $recipient['agent']->name }}</td>
                                                <td>{{ $recipient['agent']->employee_number ?? '-' }}</td>
                                                <td>{{ $recipient['agent']->position?->name ?? '-' }}</td>
                                                <td>
                                                    <span class="badge {{ $recipient['role'] == 'Manager' ? 'badge-light-primary' : 'badge-light-success' }}">
                                                        {{ $recipient['role'] }}
                                                    </span>
                                                </td>
                                                <td class="text-end" data-recipient-share="{{ $index }}">0</td>
                                            </tr>
                                        @endforeach
                                        </tbody>
                                        <tfoot>
                                        <tr class="fw-bold">
                                            <td colspan="5" class="text-end">Total</td>
                                            <td class="text-end" id="target-recipients-total">0</td>
                                        </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <x-form.modal-footer/>
    </form>
</div>
<script>
    $(document).ready(function () {
        const managerCount = {{ $managers->count() }};
        const salesCount = {{ $sales->count() }};
        const managerSharePercent = {{ $managerSharePercent }};

        const formatNumber = (value) => value.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");

        // Same split as TargetUnitService::splitBranchTarget: each manager gets
        // managerSharePercent%, the sales split the rest evenly, remainder to the first sales.
        function splitBranchTarget(amount) {
            const managerShare = Math.round(amount * managerSharePercent / 100);
            const salesAmount = Math.max(0, amount - managerShare * managerCount);
            const base = Math.floor(salesAmount / salesCount);
            const remainder = salesAmount - base * salesCount;

            const shares = Array(managerCount).fill(managerShare);
            for (let i = 0; i < salesCount; i++) {
                shares.push(base + (i < remainder ? 1 : 0));
            }
            return shares;
        }

        function updateRecipients() {
            if (salesCount === 0) {
                return;
            }
            const amount = Math.round(parseFloat(($('#total').val() || '0').replace(/,/g, '')) || 0);
            const shares = splitBranchTarget(amount);
            shares.forEach(function (share, index) {
                $('[data-recipient-share="' + index + '"]').text(formatNumber(share));
            });
            $('#target-recipients-total').text(formatNumber(shares.reduce((sum, share) => sum + share, 0)));
        }

        updateRecipients();

        $('#total').on('input', function () {
            let total = $(this).val();
            //remove comma
            total = total.replace(/,/g, '');
            let total_per_month = (total / 12).toFixed(0);

            //add comma
            total_per_month = total_per_month.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");

            //loop in every input field
            $('input[name^="amount"]').each(function () {
                $(this).val(total_per_month);
            });

            $('#total_per_month').val(total_per_month);
            updateRecipients();
        });

        $('input[name^="amount"]').on('input', function() {
            //loop amount and sum it to total
            let total = 0;
            $('input[name^="amount"]').each(function () {
                let amount = $(this).val();
                //remove comma
                amount = amount.replace(/,/g, '');
                total += parseInt(amount);
            });


            let total_per_month = (total / 12).toFixed(0);

            //add comma
            total_per_month = total_per_month.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
            $('#total_per_month').val(total_per_month);

            //add comma
            total = total.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",");
            $('#total').val(total);
            updateRecipients();
        });
    });
</script>
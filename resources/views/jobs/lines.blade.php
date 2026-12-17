<div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Line ID</th>
                <th>Material snapshot</th>
                <th>Quantity</th>
                <th>Base unit ID</th>
                <th>Rate (INR)</th>
                <th>Billing basis</th>
                <th>Indicative amount (INR)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $row)
                <tr>
                    <td>{{ $row->id }}</td>
                    <td>{{ $row->description_snapshot }}</td>
                    <td>{{ $row->quantity }}</td>
                    <td>{{ $row->uom_id }}</td>
                    <td>{{ $row->unit_rate }}</td>
                    <td>{{ $row->billing_basis }}</td>
                    <td>
                        {{ bcmul((string)$row->quantity,(string)$row->unit_rate,4) }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<p class="muted">Indicative quantity × rate, truncated to four decimals for planning only. Actual billing and taxes are handled in a future finance module.</p>

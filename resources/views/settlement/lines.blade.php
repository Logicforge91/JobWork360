<div class="table-wrap"><table><thead><tr><th>Approved invoice</th><th>Allocation INR</th></tr></thead><tbody>
@for($n=0;$n<8;$n++)
<tr><td><select name="lines[{{ $n }}][invoice_id]" aria-label="Invoice {{ $n+1 }}"><option value="">No allocation</option>@foreach($invoices as $row)@if(\App\Modules\Billing\Application\DecimalMoney::cmp($row['balance']['outstanding'],'0')>0)<option value="{{ $row['invoice']->id }}">{{ $row['invoice']->invoice_ref }} · outstanding {{ $row['balance']['outstanding'] }}</option>@endif @endforeach</select></td><td><input aria-label="Amount {{ $n+1 }}" name="lines[{{ $n }}][amount]" inputmode="decimal" placeholder="0.00"></td></tr>
@endfor
</tbody></table></div>
<p class="muted">Leave unused rows blank. Only one allocation per payment and invoice; current amounts are rechecked during review.</p>
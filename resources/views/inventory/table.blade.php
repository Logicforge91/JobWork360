<section class="panel">
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    @foreach ($columns as $column)
                        <th>{{ ucfirst(str_replace('_',' ',$column)) }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $row)
                    <tr>
                        @foreach ($columns as $column)
                            <td>{{ $row->$column??'—' }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($columns) }}">
                            No matching records.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include ('vendormaster.partials.pager')
</section>

<p x-show="!results.length" role="status"
    @class(['p-5 text-center text-sm text-gray-700', 'rounded-lg border border-gray-200 bg-white' => $card ?? false])
    x-text="search || status !== 'all' ? 'Nincs a szűrésnek megfelelő jármű.' : 'Még nincs jármű a nyilvántartásban.'"></p>

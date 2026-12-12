{{-- The padlock before an address: closed and green when it is served over HTTPS ($secured). --}}
<dock:icon
    :name="$secured ? 'lock-closed' : 'lock-open'"
    :label="$secured ? 'HTTPS' : 'HTTP'"
    :class="$secured ? 'text-success' : ''"
/>

{{-- The log of a failed operation (ShowsOperationLogs). Optional: $logTitle, $logDescription. --}}
<dock:modal
    wire:model="viewingOperationLog"
    :title="$logTitle ?? __('Log')"
    :description="$logDescription ?? __('What the commands printed.')"
>
    <dock:code
        :code="$this->operationLog()"
        language="log"
        :label="$logTitle ?? __('Log')"
        max-height="lg"
        scroll-to-end
    />
</dock:modal>

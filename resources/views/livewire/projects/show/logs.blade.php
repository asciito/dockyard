<dock:card>
    <dock:card.header
        :title="__('Container logs')"
        :description="__('The last :lines lines of docker compose logs, live while this tab is open.', ['lines' => $logLines])"
    />
    <dock:card.body>
        <livewire:container-logs
            :project="$project->slug"
            :label="__('Logs of :name', ['name' => $project->name])"
            max-height="lg"
            :key="'container-logs-'.$project->slug"
        />
    </dock:card.body>
</dock:card>

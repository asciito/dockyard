{{--
    The choice of whose Docker Dockyard uses, bound to $mode: $modes lists
    the values of the modes offered and $externalDescription describes the
    user's Docker.
--}}
<dock:radio.group :label="__('Docker that Dockyard uses')" variant="cards" wire:model.live="mode">
    @if (in_array('external', $modes, true))
        <dock:radio
            value="external"
            icon="computer-desktop"
            :label="__('Use my Docker')"
            :description="$externalDescription"
        />
    @endif
    @if (in_array('managed', $modes, true))
        <dock:radio
            value="managed"
            icon="server-stack"
            :label="__('Let Dockyard use its own')"
            :description="__('A Colima machine of its own, that only Dockyard uses. It is installed with Homebrew.')"
        />
    @endif
</dock:radio.group>

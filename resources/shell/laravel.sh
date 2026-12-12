# Managed by Dockyard: mounted read-only at /etc/profile.d/dockyard.sh in the
# containers of Laravel projects. Login shells read it from /etc/profile.d, and
# `dockyard shell` loads it as the rc file of bash (or through ENV for sh).

if [ -z "${DOCKYARD_PROFILE_LOADED:-}" ]; then
    DOCKYARD_PROFILE_LOADED=1

    case $- in
        *i*) dockyard_interactive=1 ;;
        *) dockyard_interactive= ;;
    esac

    # As bash's --rcfile it replaces ~/.bashrc: keep the image's own setup.
    if [ -n "$dockyard_interactive" ] && [ -n "${BASH_VERSION:-}" ] && ! shopt -q login_shell; then
        [ -r /etc/bash.bashrc ] && . /etc/bash.bashrc
        [ -r "$HOME/.bashrc" ] && . "$HOME/.bashrc"
    fi

    # Runs only from the folder that holds the project's artisan file.
    if command -v php >/dev/null 2>&1; then
        artisan() {
            if [ ! -f artisan ]; then
                printf 'artisan: there is no artisan file in %s\n' "$PWD" >&2
                return 1
            fi

            php artisan "$@"
        }
    fi

    if [ -n "$dockyard_interactive" ]; then
        ls --color=auto -d / >/dev/null 2>&1 && alias ls='ls --color=auto'
        echo dockyard | grep --color=auto dockyard >/dev/null 2>&1 && alias grep='grep --color=auto'

        if [ -n "${BASH_VERSION:-}" ]; then
            PS1='\[\e[1;32m\]\u@\h\[\e[0m\]:\[\e[1;34m\]\w\[\e[0m\]\$ '
        fi
    fi

    unset dockyard_interactive
fi

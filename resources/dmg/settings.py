# How dmgbuild lays out Dockyard's DMG. resources/dmg/build.sh runs it from the
# root of the repository and passes the built app in `defines['app']`.
#
# The window shows the whole background (540x380) below its 30 px title bar:
# window_rect measures the window, title bar included. Finder's path and status
# bars are the user's global settings, so a window may lose its bottom 28 px to
# them; nothing the user needs sits there. With background@2x.png next to
# background.png, dmgbuild joins them into one image for Retina screens. The
# icons' positions are their centres, and the arrow in background.svg points
# from one to the other.

import os.path

app = defines['app']
app_name = os.path.basename(app)

format = 'ULFO'
filesystem = 'APFS'

files = [app]
symlinks = {'Applications': '/Applications'}
icon = 'public/icon.icns'

background = 'resources/dmg/background.png'
window_rect = ((200, 120), (540, 410))
default_view = 'icon-view'
show_status_bar = False
show_tab_view = False
show_toolbar = False
show_pathbar = False
show_sidebar = False

icon_size = 128
text_size = 13
icon_locations = {
    app_name: (140, 190),
    'Applications': (400, 190),
}

{{-- What 4xx and 5xx show: a failure that has no screen of its own. --}}
@include('errors.page', [
    'icon' => 'exclamation-triangle',
    'title' => __('Dockyard could not show this page'),
    'description' => __('Try again. If it keeps happening, the details are in Dockyard\'s log, in Settings › Maintenance.'),
    'home' => true,
    'retry' => true,
])

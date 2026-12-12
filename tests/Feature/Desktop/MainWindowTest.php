<?php

use App\Desktop\MainWindow;
use Native\Desktop\Facades\App;
use Native\Desktop\Facades\Window;
use Native\Desktop\Windows\Window as NativeWindow;

test('the main window opens on the projects list', function () {
    $window = $this->expectMainWindowOpened();

    app(MainWindow::class)->open();

    $window->shouldHaveReceived('url')->with(route('projects.index'));
});

test('the main window can open at a given url', function () {
    $window = $this->expectMainWindowOpened();

    app(MainWindow::class)->open('/addons');

    $window->shouldHaveReceived('url')->with('/addons');
});

test('opening the main window while it is open focuses it instead', function () {
    $this->expectMainWindowOpened();
    app(MainWindow::class)->open();
    Window::shouldReceive('open')->never();
    App::shouldReceive('focus')->once();

    app(MainWindow::class)->open();
});

test('opening the main window at a url while it is open takes it there', function () {
    $this->expectMainWindowOpened();
    app(MainWindow::class)->open();
    $window = Mockery::spy(NativeWindow::class);
    Window::shouldReceive('get')->once()->with(MainWindow::ID)->andReturn($window);
    App::shouldReceive('focus')->once();

    app(MainWindow::class)->open('/addons');

    $window->shouldHaveReceived('url')->with('/addons');
});

test('forcing the main window opens it even when it is marked as open', function () {
    $this->expectMainWindowOpened();
    app(MainWindow::class)->open();
    $this->expectMainWindowOpened();
    App::shouldReceive('focus')->never();

    app(MainWindow::class)->open(force: true);
});

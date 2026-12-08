document.querySelectorAll('.training-widget-frame').forEach(frame => {
    let observer;
    function fitWidget() {
        observer?.disconnect();
        const body = frame.contentDocument?.body;
        if (!body) return;
        const resize = () => {
            const layoutHeight = Math.max(body.getBoundingClientRect().height, body.scrollHeight);
            const height = Math.ceil(layoutHeight);
            if (height > 0 && frame.height !== String(height)) frame.height = String(height);
        };
        observer = new ResizeObserver(resize);
        observer.observe(body);
        resize();
    }
    frame.addEventListener('load', fitWidget);
    if (frame.contentDocument?.URL !== 'about:blank') fitWidget();
});

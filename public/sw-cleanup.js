// Deletes the copies of visited pages that earlier versions of the app kept on the device.
self.addEventListener('activate', (event) => {
    event.waitUntil(caches.delete('inertia-pages'));
});

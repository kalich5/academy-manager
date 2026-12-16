/**
 * Academy Manager teacher PWA service worker.
 *
 * Online-first (V1): the shell and its assets are cached only so the app can start without a network.
 * API responses (/wp-json/) are never cached: they are per teacher and private.
 */
const CACHE = 'academy-manager-__VERSION__';

self.addEventListener( 'install', ( event ) => {
	event.waitUntil( caches.open( CACHE ).then( ( cache ) => cache.add( self.registration.scope ) ).then( () => self.skipWaiting() ) );
} );

self.addEventListener( 'activate', ( event ) => {
	event.waitUntil(
		caches.keys()
			.then( ( keys ) => Promise.all( keys.filter( ( key ) => key.startsWith( 'academy-manager-' ) && key !== CACHE ).map( ( key ) => caches.delete( key ) ) ) )
			.then( () => self.clients.claim() )
	);
} );

self.addEventListener( 'fetch', ( event ) => {
	const request = event.request;
	const url = new URL( request.url );
	if ( request.method !== 'GET' || url.pathname.includes( '/wp-json/' ) || url.search.includes( 'rest_route=' ) ) {
		return;
	}
	const isShell = request.mode === 'navigate';
	const isAsset = url.pathname.includes( '/assets/teacher/' );
	if ( ! isShell && ! isAsset ) {
		return;
	}
	// Network first; fall back to the cached copy when offline.
	event.respondWith(
		fetch( request )
			.then( ( response ) => {
				if ( response.ok ) {
					const copy = response.clone();
					caches.open( CACHE ).then( ( cache ) => cache.put( isShell ? self.registration.scope : request, copy ) );
				}
				return response;
			} )
			.catch( () => caches.match( isShell ? self.registration.scope : request ) )
	);
} );

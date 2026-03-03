// Service Worker for Egoluck PWA
const CACHE_VERSION = 'v2.0';
const CACHE_NAME = `egoluck-cache-${CACHE_VERSION}`;

// Static assets to cache on install
const STATIC_ASSETS = [
  // Core HTML
  '/pwa/index.php',
  
  // Manifest and icons
  '/pwa/manifest.json',
  '/pwa/icons/logo.png',
  '/pwa/icons/icon-72x72.png',
  '/pwa/icons/icon-96x96.png',
  '/pwa/icons/icon-128x128.png',
  '/pwa/icons/icon-144x144.png',
  '/pwa/icons/icon-152x152.png',
  '/pwa/icons/icon-192x192.png',
  '/pwa/icons/icon-512x512.png',
  
  // Offline page
  '/pwa/offline.html',
  
  // External CSS (will cache on first load)
  'https://cdn.tailwindcss.com',
  'https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css'
];

// Dynamic routes to cache (API calls, pages)
const DYNAMIC_ROUTES = [
  '/api/',
  '/spin',
  '/rewards',
  '/profile'
];

// Offline fallback page
const OFFLINE_PAGE = '/pwa/offline.html';

// ====================
// INSTALL EVENT
// ====================
self.addEventListener('install', event => {
  console.log('🚀 Service Worker: Installing...');
  
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then(cache => {
        console.log('📦 Caching static assets...');
        return cache.addAll(STATIC_ASSETS)
          .then(() => {
            console.log('✅ All static assets cached');
            return self.skipWaiting();
          })
          .catch(error => {
            console.error('❌ Cache addAll failed:', error);
          });
      })
  );
});

// ====================
// ACTIVATE EVENT
// ====================
self.addEventListener('activate', event => {
  console.log('🔄 Service Worker: Activating...');
  
  // Clean up old caches
  event.waitUntil(
    caches.keys().then(cacheNames => {
      return Promise.all(
        cacheNames.map(cacheName => {
          if (cacheName !== CACHE_NAME) {
            console.log(`🗑️ Deleting old cache: ${cacheName}`);
            return caches.delete(cacheName);
          }
        })
      );
    })
    .then(() => {
      console.log('✅ Service Worker activated and ready');
      return self.clients.claim();
    })
  );
});

// ====================
// FETCH EVENT (Advanced Strategy)
// ====================
self.addEventListener('fetch', event => {
  const request = event.request;
  const url = new URL(request.url);
  
  // Skip non-GET requests and chrome-extension
  if (request.method !== 'GET' || 
      request.url.startsWith('chrome-extension://')) {
    return;
  }
  
  // Strategy: Cache First, Network Fallback with Offline Support
  event.respondWith(
    caches.match(request)
      .then(cachedResponse => {
        
        // 1. If cached and valid, return it
        if (cachedResponse) {
          console.log(`📦 Serving from cache: ${url.pathname}`);
          
          // Update cache in background (stale-while-revalidate)
          fetchAndCache(request);
          
          return cachedResponse;
        }
        
        // 2. Not in cache, try network
        return fetch(request)
          .then(networkResponse => {
            // Check if valid response
            if (!networkResponse || 
                networkResponse.status !== 200 || 
                networkResponse.type !== 'basic') {
              return networkResponse;
            }
            
            // Clone response for cache
            const responseToCache = networkResponse.clone();
            
            // Cache the new resource
            caches.open(CACHE_NAME)
              .then(cache => {
                // Only cache same-origin requests
                if (url.origin === location.origin) {
                  console.log(`💾 Caching new resource: ${url.pathname}`);
                  cache.put(request, responseToCache);
                }
              });
            
            return networkResponse;
          })
          .catch(error => {
            console.log('🌐 Network error, showing offline content:', error);
            
            // Offline strategies based on request type
            return handleOfflineRequest(request, url);
          });
      })
  );
});

// ====================
// HELPER FUNCTIONS
// ====================

// Background cache update
function fetchAndCache(request) {
  return fetch(request)
    .then(response => {
      if (response && response.status === 200) {
        const responseToCache = response.clone();
        caches.open(CACHE_NAME)
          .then(cache => cache.put(request, responseToCache));
      }
    })
    .catch(() => {
      console.log('Background fetch failed for:', request.url);
    });
}

// Handle offline requests
function handleOfflineRequest(request, url) {
  // For HTML pages, show offline page
  if (request.headers.get('accept').includes('text/html')) {
    return caches.match(OFFLINE_PAGE)
      .then(offlineResponse => offlineResponse || 
        new Response('<h1>You are offline</h1>', {
          headers: { 'Content-Type': 'text/html' }
        })
      );
  }
  
  // For API calls, return cached response if available
  if (url.pathname.startsWith('/api/')) {
    return caches.match(request)
      .then(cachedApiResponse => {
        if (cachedApiResponse) {
          return cachedApiResponse;
        }
        return new Response(
          JSON.stringify({ 
            error: 'You are offline', 
            cached: false 
          }),
          { 
            headers: { 
              'Content-Type': 'application/json',
              'X-Offline': 'true'
            } 
          }
        );
      });
  }
  
  // For images, return placeholder
  if (request.url.match(/\.(jpg|jpeg|png|gif|webp|svg)$/)) {
    return caches.match('/pwa/icons/logo.png')
      .then(image => image ||
        new Response('', {
          headers: { 'Content-Type': 'image/svg+xml' }
        })
      );
  }
  
  // For CSS/JS, try to return from cache
  if (request.url.match(/\.(css|js)$/)) {
    return caches.match(request);
  }
  
  // Default fallback
  return new Response('Network error - Please check your connection', {
    status: 503,
    statusText: 'Service Unavailable',
    headers: { 'Content-Type': 'text/plain' }
  });
}

// ====================
// PUSH NOTIFICATIONS (iOS 16.4+)
// ====================
self.addEventListener('push', event => {
  if (!event.data) return;
  
  const data = event.data.json();
  const options = {
    body: data.body || 'New notification from Egoluck',
    icon: '/pwa/icons/logo.png',
    badge: '/pwa/icons/logo.png',
    vibrate: [100, 50, 100],
    data: {
      url: data.url || '/'
    },
    actions: [
      {
        action: 'open',
        title: 'Open App'
      },
      {
        action: 'close',
        title: 'Close'
      }
    ]
  };
  
  event.waitUntil(
    self.registration.showNotification(data.title || 'Egoluck', options)
  );
});

// Handle notification click
self.addEventListener('notificationclick', event => {
  event.notification.close();
  
  if (event.action === 'open') {
    event.waitUntil(
      clients.openWindow(event.notification.data.url)
    );
  }
});

// ====================
// BACKGROUND SYNC (For future use)
// ====================
self.addEventListener('sync', event => {
  if (event.tag === 'sync-data') {
    event.waitUntil(syncPendingData());
  }
});

async function syncPendingData() {
  // Implement your background sync logic here
  // This runs when user comes back online
  console.log('🔄 Syncing pending data...');
  
  // Example: Sync forms or game data
  try {
    const pendingItems = await getPendingItems();
    
    for (const item of pendingItems) {
      await syncItem(item);
    }
    
    console.log('✅ Data sync completed');
  } catch (error) {
    console.error('❌ Sync failed:', error);
  }
}

// Placeholder functions for background sync
async function getPendingItems() {
  // Get items from IndexedDB
  return [];
}

async function syncItem(item) {
  // Sync individual item to server
  return Promise.resolve();
}

// ====================
// PERIODIC SYNC (For updates)
// ====================
self.addEventListener('periodicsync', event => {
  if (event.tag === 'update-cache') {
    event.waitUntil(updateCache());
  }
});

async function updateCache() {
  // Update cached resources periodically
  console.log('🔄 Periodic cache update');
  
  const cache = await caches.open(CACHE_NAME);
  const cachedUrls = await cache.keys();
  
  for (const request of cachedUrls) {
    try {
      const networkResponse = await fetch(request);
      if (networkResponse.ok) {
        await cache.put(request, networkResponse.clone());
      }
    } catch (error) {
      console.log(`Failed to update: ${request.url}`);
    }
  }
}

console.log('🎯 Egoluck Service Worker loaded successfully!');

// Add this to your service-worker.js file
const OFFLINE_URL = '/pwa/offline.html';

// In the install event:
const PRECACHE_URLS = [
    '/pwa/offline.html',  // Add this line
    // ... other URLs
];

// In the fetch event, add this in the catch block:
.catch((error) => {
    console.log('🌐 Network error, showing offline page:', error);
    
    // If request is for HTML, return offline page
    if (event.request.headers.get('accept').includes('text/html')) {
        return caches.match(OFFLINE_URL)
            .then(response => response || 
                new Response('<h1>You are offline</h1>', {
                    headers: { 'Content-Type': 'text/html' }
                })
            );
    }
    // ... rest of your offline handling code
});
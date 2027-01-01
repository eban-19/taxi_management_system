const DETECTED_BASE_PATH = window.location.pathname.startsWith('/taxi_management_system')
    ? '/taxi_management_system'
    : '';

const APP_CONFIG = {
    BASE_PATH: DETECTED_BASE_PATH,
    API_BASE_URL: `${DETECTED_BASE_PATH}/api`,
    MAP_TILE_URL: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
    MAP_ATTRIBUTION: '&copy; OpenStreetMap contributors',
    DEFAULT_MAP_CENTER: [40.7128, -74.0060],
    DEFAULT_MAP_ZOOM: 12
};

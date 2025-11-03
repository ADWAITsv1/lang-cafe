document.addEventListener('DOMContentLoaded', () => {
    // --- DOM Elements ---
    const formView = document.getElementById('form-view');
    const statusView = document.getElementById('status-view');
    const checkinBtn = document.getElementById('checkin-btn');
    const cancelBtn = document.getElementById('cancel-checkin-btn');
    const msgArea = document.getElementById('message-area');
    const mapPrompt = document.getElementById('map-prompt');
    // Navigation and status buttons
    const viewMapBtn = document.getElementById('view-map-btn');
    const backToStatusBtn = document.getElementById('back-to-status-btn');
    const backToStatusArea = document.getElementById('back-to-status-area');
    const refreshBtn = document.getElementById('refresh-status-btn');
    const loadingScreen = document.getElementById('loading-screen');

    // --- State Variables ---
    let map, selectedCafeId = null, isLoading = false, currentUserCheckIn = null, allCafes = [];
    const markers = {};

    // --- UI & Message Functions ---
    function setLoading(state) {
        isLoading = state;
        loadingScreen.style.display = state ? 'flex' : 'none';
        checkinBtn.disabled = isLoading || !selectedCafeId;
        cancelBtn.disabled = isLoading;
        refreshBtn.disabled = isLoading;
    }
    
    function showMessage(txt, type = 'info') {
        const icons = { success: 'fa-check-circle', error: 'fa-exclamation-circle', info: 'fa-info-circle' };
        const el = document.createElement('div');
        el.className = `message ${type}`;
        el.innerHTML = `<i class="fas ${icons[type]}"></i><span>${txt}</span><button class="message-close" onclick="this.parentElement.style.opacity=0;setTimeout(()=>this.parentElement.remove(),300)">&times;</button>`;
        msgArea.prepend(el);
        setTimeout(() => { if(el) el.style.opacity = 0; }, 4500);
        setTimeout(() => { if(el) el.remove(); }, 5000);
    }
    
    function showStatusView() {
        formView.classList.add('hidden');
        statusView.classList.remove('hidden');
    }

    function showMapView() {
        statusView.classList.add('hidden');
        formView.classList.remove('hidden');
        // Only show the "back to status" button if the user is actually checked in
        backToStatusArea.classList.toggle('hidden', !currentUserCheckIn);
        // This is crucial to ensure the map tiles render correctly after being hidden
        if (map) {
            setTimeout(() => map.invalidateSize(), 100);
        }
    }

    // --- Core Application Logic ---
    function updateUI() {
        if (currentUserCheckIn) {
            // Find the full cafe object to get the latest count
            const cafe = allCafes.find(c => c.id === currentUserCheckIn.cafe_id);
            // Populate the status view with the user's check-in data
            document.getElementById('status-nickname').textContent = currentUserCheckIn.nickname;
            document.getElementById('status-cafe-name').textContent = currentUserCheckIn.cafename;
            document.getElementById('checkin-time').textContent = new Date(currentUserCheckIn.checkin_time).toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' });
            document.getElementById('current-count').textContent = cafe ? cafe.count : 0;
            // Decide which view to show. Default to status view when checked in.
            showStatusView();
        } else {
            // If not checked in, always show the map/form view
            showMapView();
        }
    }

    function initMap() {
        if (map) return; // Prevent re-initialization
        map = L.map('map').setView([35.68, 139.73], 12);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { 
            attribution: '&copy; OpenStreetMap contributors' 
        }).addTo(map);
    }

    function renderMarkers() {
        Object.values(markers).forEach(m => m.remove()); // Clear old markers
        
        allCafes.forEach(cafe => {
            const isUserHere = currentUserCheckIn && currentUserCheckIn.cafe_id === cafe.id;
            const isSelected = selectedCafeId === cafe.id;
            
            let markerClass = 'marker-empty';
            if (isUserHere) markerClass = 'marker-user';
            else if (isSelected) markerClass = 'marker-selected';
            else if (cafe.count >= 6) markerClass = 'marker-busy';
            else if (cafe.count >= 3) markerClass = 'marker-moderate';
            else if (cafe.count >= 1) markerClass = 'marker-quiet';

            // Use the new pin-style marker with an appropriate icon
            const iconClass = isUserHere ? 'fa-user-check' : 'fa-coffee';
            const icon = L.divIcon({
                html: `<div class="custom-div-icon ${markerClass}"><div class="marker-pin"><i class="fas ${iconClass}"></i></div></div>`,
                className: '', // This is important to override default Leaflet styles
                iconSize: [30, 42],
                iconAnchor: [15, 42] // Anchor at the bottom point of the pin
            });
            
            const marker = L.marker([cafe.lat, cafe.lon], { icon })
                .addTo(map)
                .bindPopup(`<b>${cafe.name}</b><br>${cafe.count} people here.`);
            
            marker.on('click', () => {
                if (isLoading) return;
                selectedCafeId = cafe.id;
                mapPrompt.innerHTML = `<i class="fas fa-map-marker-alt"></i> Selected: <strong>${cafe.name}</strong>`;
                checkinBtn.disabled = false;
                renderMarkers(); // Re-render all markers to show the new selection style
            });
            markers[cafe.id] = marker;
        });
    }

    async function loadData() {
        setLoading(true);
        try {
            initMap();
            const res = await fetch('./get_cafes.php', { cache: 'no-store' });
            if (!res.ok) throw new Error(`Network error: ${res.statusText}`);
            const data = await res.json();
            if (data.status !== 'success') throw new Error(data.message || 'Failed to load data.');
            
            // Store data in global state variables
            allCafes = data.cafes;
            currentUserCheckIn = data.user_check_in;
            
            renderMarkers();
            updateUI(); // This will decide which view to show
        } catch (err) {
            console.error("Data loading failed:", err);
            showMessage('Failed to load café data. Please refresh.', 'error');
        } finally {
            setLoading(false);
        }
    }

    async function doCheckIn() {
        const nickname = document.getElementById('nickname').value.trim();
        const speaks = document.getElementById('speaks').value.trim();
        const learns = document.getElementById('learns').value.trim();

        if (!nickname || !speaks || !learns) return showMessage('Please fill in all your details.', 'error');
        if (!selectedCafeId) return showMessage('Please select a café on the map.', 'error');

        setLoading(true);
        try {
            const res = await fetch('./check_in.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ nickname, speaks, learns, cafeId: selectedCafeId })
            });
            const result = await res.json();
            if (result.status !== 'success') throw new Error(result.message);
            showMessage(result.message, 'success');
            await loadData(); // Reload all data to get the new check-in status
        } catch (err) {
            showMessage(`Check-in failed: ${err.message}`, 'error');
        } finally {
            setLoading(false);
        }
    }

    async function doCancel() {
        setLoading(true);
        try {
            const res = await fetch('./cancel.php', { method: 'POST' });
            const result = await res.json();
            if (result.status !== 'success') throw new Error(result.message);
            showMessage(result.message, 'success');
            selectedCafeId = null; // Clear selection state
            await loadData(); // Reload data to reflect cancellation
        } catch (err) {
            showMessage(`Cancellation failed: ${err.message}`, 'error');
        } finally {
            setLoading(false);
        }
    }

    // --- Event Listeners ---
    checkinBtn.addEventListener('click', doCheckIn);
    cancelBtn.addEventListener('click', doCancel);
    refreshBtn.addEventListener('click', loadData);
    // New navigation listeners
    viewMapBtn.addEventListener('click', showMapView);
    backToStatusBtn.addEventListener('click', showStatusView);

    // --- Initial Application Load ---
    loadData();
});

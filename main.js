// main.js

// Login function
async function login(event) {
    event.preventDefault();
    const email = document.getElementById('email').value;
    const password = document.getElementById('password').value;
    try {
        const response = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `action=login&email=${encodeURIComponent(email)}&password=${encodeURIComponent(password)}`,
            credentials: 'include'
        });
        const data = await response.json();
        if (data.success) {
            window.location.href = data.role === 'HSA' ? 'hsa_dashboard.html' : 'admin_dashboard.html';
        } else {
            alert(data.error || 'Login failed');
        }
    } catch (error) {
        console.error('Login error:', error);
        alert('Failed to connect to server');
    }
}

// Logout function
async function logout() {
    try {
        const response = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=logout',
            credentials: 'include'
        });
        const data = await response.json();
        if (data.success) {
            window.location.href = 'login.html';
        }
    } catch (error) {
        console.error('Logout error:', error);
        alert('Failed to logout');
    }
}

// Check session
async function checkSession() {
    try {
        const response = await fetch('api.php?action=check_session', { credentials: 'include' });
        const data = await response.json();
        if (!data.logged_in) {
            window.location.href = 'login.html';
        }
        return data;
    } catch (error) {
        console.error('Session check error:', error);
        window.location.href = 'login.html';
    }
}

// Load dashboard stats
async function loadDashboard() {
    try {
        const response = await fetch('api.php?action=dashboard_stats', { credentials: 'include' });
        const stats = await response.json();
        if (stats.error) {
            console.error('Dashboard stats error:', stats.error);
            alert('Failed to load dashboard data: ' + stats.error);
            return;
        }
        document.querySelector('.total-cases').textContent = stats.totalCases || 0;
        document.querySelector('.active-cases').textContent = stats.activeCases || 0;
        document.querySelector('.active-alerts').textContent = stats.activeAlerts || 0;
        document.querySelector('.lab-results').textContent = stats.labResults || 0;
        document.querySelector('.pending-lab-results').textContent = stats.pendingLabResults || 0;
    } catch (error) {
        console.error('Load dashboard error:', error);
        alert('Failed to load dashboard: Network error');
    }
}

// Load disease distribution chart
async function loadDiseaseDistribution() {
    try {
        const response = await fetch('api.php?action=disease_distribution', { credentials: 'include' });
        const data = await response.json();
        if (data.error) {
            console.error('Disease distribution error:', data.error);
            return;
        }
        const ctx = document.querySelector('#disease-chart')?.getContext('2d');
        if (ctx) {
            new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: data.labels,
                    datasets: [{
                        label: 'Disease Cases',
                        data: data.data,
                        backgroundColor: ['#36A2EB', '#FF6384', '#FFCE56', '#4BC0C0'],
                        borderColor: ['#36A2EB', '#FF6384', '#FFCE56', '#4BC0C0'],
                        borderWidth: 1
                    }]
                },
                options: {
                    scales: {
                        y: { beginAtZero: true, title: { display: true, text: 'Number of Cases' } },
                        x: { title: { display: true, text: 'Disease' } }
                    },
                    plugins: {
                        legend: { display: true },
                        title: { display: true, text: 'Disease Distribution' }
                    }
                }
            });
        }
    } catch (error) {
        console.error('Disease distribution error:', error);
    }
}

// Load cases trend chart
async function loadCasesTrend() {
    try {
        const period = document.querySelector('#trend-period')?.value || 'Last 7 days';
        const response = await fetch(`api.php?action=cases_trend&period=${encodeURIComponent(period)}`, { credentials: 'include' });
        const data = await response.json();
        if (data.error) {
            console.error('Cases trend error:', data.error);
            return;
        }
        const ctx = document.querySelector('#trend-chart')?.getContext('2d');
        if (ctx) {
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: data.labels,
                    datasets: [{
                        label: 'Cases Over Time',
                        data: data.data,
                        borderColor: '#36A2EB',
                        fill: false
                    }]
                },
                options: {
                    scales: {
                        y: { beginAtZero: true, title: { display: true, text: 'Number of Cases' } },
                        x: { title: { display: true, text: 'Date' } }
                    },
                    plugins: {
                        legend: { display: true },
                        title: { display: true, text: 'Cases Trend' }
                    }
                }
            });
        }
    } catch (error) {
        console.error('Cases trend error:', error);
    }
}

// Load map for disease mapping
async function loadMap() {
    try {
        const map = L.map('map').setView([0, 0], 2);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap'
        }).addTo(map);
        const response = await fetch('api.php?action=disease_distribution', { credentials: 'include' });
        const data = await response.json();
        if (data.error) {
            console.error('Map data error:', data.error);
            return;
        }
        // Mock coordinates (replace with real data)
        data.labels.forEach((disease, i) => {
            L.marker([Math.random() * 90 - 45, Math.random() * 180 - 90])
                .addTo(map)
                .bindPopup(`${disease}: ${data.data[i]} cases`);
        });
    } catch (error) {
        console.error('Map error:', error);
    }
}

// Register new case
async function registerCase(event) {
    event.preventDefault();
    try {
        const patientName = document.getElementById('patient-name').value;
        const disease = document.getElementById('disease').value;
        const location = document.getElementById('location').value;
        const dateDiagnosed = document.getElementById('date-diagnosed').value;

        // Validate inputs
        if (!patientName || !disease || !location || !dateDiagnosed) {
            alert('All fields are required');
            return;
        }

        // Ensure date is in YYYY-MM-DD format
        const formattedDate = new Date(dateDiagnosed).toISOString().split('T')[0];
        if (formattedDate === 'Invalid Date') {
            alert('Invalid date format. Please use YYYY-MM-DD');
            return;
        }

        const body = `action=register_case&patient_name=${encodeURIComponent(patientName)}&suspected_disease=${encodeURIComponent(disease)}&location=${encodeURIComponent(location)}&date_diagnosed=${encodeURIComponent(formattedDate)}`;
        console.log('Request body:', body); // Debug log

        const response = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body,
            credentials: 'include'
        });
        const data = await response.json();
        console.log('Response data:', data); // Debug log
        alert(data.success ? 'Case registered successfully' : data.error || 'An error occurred. Please try again.');
        if (data.success) {
            loadRecentCases();
            document.getElementById('case-form').reset(); // Reset form
        }
    } catch (error) {
        console.error('Register case error:', error);
        alert('Failed to register case: Network error');
    }
}

// Load recent cases
async function loadRecentCases() {
    try {
        const response = await fetch('api.php?action=get_cases', { credentials: 'include' });
        const cases = await response.json();
        if (cases.error) {
            console.error('Recent cases error:', cases.error);
            return;
        }
        const tableBody = document.querySelector('#recent-cases tbody');
        if (tableBody) {
            tableBody.innerHTML = cases.map(c => `
                <tr>
                    <td>${c.patient_name || 'Unknown'}</td>
                    <td>${c.suspected_disease || 'Not specified'}</td>
                    <td>${c.location || 'Unknown'}</td>
                    <td>${c.date_diagnosed ? new Date(c.date_diagnosed).toLocaleDateString() : 'Invalid Date'}</td>
                </tr>
            `).join('');
        }
    } catch (error) {
        console.error('Load cases error:', error);
    }
}

// Create new alert
async function createAlert(event) {
    event.preventDefault();
    try {
        const title = document.getElementById('alert-title').value;
        const alertType = document.getElementById('alert-type').value;
        const priority = document.getElementById('alert-priority').value;
        const location = document.getElementById('alert-location').value;
        const message = document.getElementById('alert-message').value;
        const response = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `action=create_alert&title=${encodeURIComponent(title)}&alert_type=${encodeURIComponent(alertType)}&priority=${encodeURIComponent(priority)}&location=${encodeURIComponent(location)}&message=${encodeURIComponent(message)}`,
            credentials: 'include'
        });
        const data = await response.json();
        alert(data.success ? 'Alert created' : data.error || 'Failed to create alert');
        if (data.success) loadRecentAlerts();
    } catch (error) {
        console.error('Create alert error:', error);
        alert('Failed to create alert');
    }
}

// Load recent alerts
async function loadRecentAlerts() {
    try {
        const response = await fetch('api.php?action=get_alerts', { credentials: 'include' });
        const alerts = await response.json();
        if (alerts.error) {
            console.error('Recent alerts error:', alerts.error);
            return;
        }
        const tableBody = document.querySelector('#current-alerts tbody');
        if (tableBody) {
            tableBody.innerHTML = alerts.map(a => `
                <tr>
                    <td>${a.title}</td>
                    <td>${a.message}</td>
                    <td>${a.location}</td>
                    <td>${a.priority}</td>
                    <td>${a.created_at}</td>
                </tr>
            `).join('');
        }
    } catch (error) {
        console.error('Load alerts error:', error);
    }
}

// Add lab result
async function addLabResult(event) {
    event.preventDefault();
    try {
        const patientId = document.getElementById('patient-id').value;
        const testType = document.getElementById('test-type').value;
        const result = document.getElementById('test-result').value;
        const testDate = document.getElementById('test-date').value;
        const response = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `action=add_lab_result&patient_id=${encodeURIComponent(patientId)}&test_type=${encodeURIComponent(testType)}&result=${encodeURIComponent(result)}&test_date=${encodeURIComponent(testDate)}`,
            credentials: 'include'
        });
        const data = await response.json();
        alert(data.success ? 'Lab result added' : data.error || 'Failed to add lab result');
        if (data.success) loadRecentLabResults();
    } catch (error) {
        console.error('Add lab result error:', error);
        alert('Failed to add lab result');
    }
}

// Load recent lab results
async function loadRecentLabResults() {
    try {
        const response = await fetch('api.php?action=get_lab_results', { credentials: 'include' });
        const results = await response.json();
        if (results.error) {
            console.error('Recent lab results error:', results.error);
            return;
        }
        const tableBody = document.querySelector('#recent-lab-results tbody');
        if (tableBody) {
            tableBody.innerHTML = results.map(r => `
                <tr>
                    <td>${r.patient_id}</td>
                    <td>${r.test_type}</td>
                    <td>${r.result}</td>
                    <td>${r.test_date}</td>
                    <td>${r.status}</td>
                </tr>
            `).join('');
        }
    } catch (error) {
        console.error('Load lab results error:', error);
    }
}

// Load users (admin dashboard)
async function loadUsers() {
    try {
        const response = await fetch('api.php?action=get_users', { credentials: 'include' });
        const users = await response.json();
        if (users.error) {
            console.error('Users error:', users.error);
            return;
        }
        const tableBody = document.querySelector('#user-list tbody');
        if (tableBody) {
            tableBody.innerHTML = users.map(u => `
                <tr>
                    <td>${u.email}</td>
                    <td>${u.name}</td>
                    <td>${u.role}</td>
                </tr>
            `).join('');
        }
    } catch (error) {
        console.error('Load users error:', error);
    }
}

// Add new user (admin dashboard)
async function addUser(event) {
    event.preventDefault();
    try {
        const email = document.getElementById('user-email').value;
        const password = document.getElementById('user-password').value;
        const name = document.getElementById('user-name').value;
        const role = document.getElementById('user-role').value;
        const response = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `action=add_user&email=${encodeURIComponent(email)}&password=${encodeURIComponent(password)}&name=${encodeURIComponent(name)}&role=${encodeURIComponent(role)}`,
            credentials: 'include'
        });
        const data = await response.json();
        alert(data.success ? 'User added' : data.error || 'Failed to add user');
        if (data.success) loadUsers();
    } catch (error) {
        console.error('Add user error:', error);
        alert('Failed to add user');
    }
}

// Initialize page-specific functionality
if (window.location.pathname.includes('login.html')) {
    document.getElementById('login-form')?.addEventListener('submit', login);
} else if (window.location.pathname.includes('hsa_dashboard.html')) {
    checkSession().then(() => {
        loadDashboard();
        loadDiseaseDistribution();
        loadCasesTrend();
        loadRecentCases();
        loadRecentAlerts();
    });
} else if (window.location.pathname.includes('disease_mapping.html')) {
    checkSession().then(loadMap);
} else if (window.location.pathname.includes('case_registration.html')) {
    checkSession().then(() => {
        document.getElementById('case-form')?.addEventListener('submit', registerCase);
        loadRecentCases();
    });
} else if (window.location.pathname.includes('alerts.html')) {
    checkSession().then(() => {
        document.getElementById('alert-form')?.addEventListener('submit', createAlert);
        loadRecentAlerts();
    });
} else if (window.location.pathname.includes('lab_results.html')) {
    checkSession().then(() => {
        document.getElementById('lab-result-form')?.addEventListener('submit', addLabResult);
        loadRecentLabResults();
    });
} else if (window.location.pathname.includes('admin_dashboard.html')) {
    checkSession().then(() => {
        document.getElementById('user-form')?.addEventListener('submit', addUser);
        loadUsers();
    });
}
document.querySelector('.logout')?.addEventListener('click', logout);
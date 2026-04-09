// admin.js - Complete Admin Panel JavaScript

const API_ENDPOINT = './api.php';

let USERS = [];
let ADS = [];
let TXNS = [];
let IPLOGS = [];
let txnFilter = 'all';
let selectedUserId = null;
let currentAdminTab = 'overview';

const ADMIN_TAB_IDS = ['overview', 'users', 'ads-mgmt', 'transactions', 'analytics', 'ip-logs', 'settings'];
const ADMIN_TAB_STORAGE_KEY = 'moburst_admin_tab';

function setMobileTabActive(btn) {
  document.querySelectorAll('.admin-tab-nav button').forEach(b => b.classList.remove('active'));
  if (btn) btn.classList.add('active');
}

function restoreAdminTabFromStorage() {
  const saved = localStorage.getItem(ADMIN_TAB_STORAGE_KEY);
  const tab = saved && ADMIN_TAB_IDS.includes(saved) ? saved : 'overview';
  currentAdminTab = tab;
  showAdminTab(tab);
  // Sync mobile tab nav active state
  document.querySelectorAll('.admin-tab-nav button').forEach(btn => {
    const onclick = btn.getAttribute('onclick') || '';
    if (onclick.includes("'" + tab + "'")) btn.classList.add('active');
    else btn.classList.remove('active');
  });
}

// =============================================
// API CALLS
// =============================================
async function apiCall(action, data = {}) {
  const res = await fetch(`${API_ENDPOINT}?action=${encodeURIComponent(action)}`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(data),
  });
  const json = await res.json().catch(() => ({}));
  if (!json || json.ok !== true) throw new Error(json?.error || 'Request failed');
  return json;
}

// =============================================
// ADMIN LOGIN - FIXED VERSION
// =============================================
async function adminLogin() {
  const username = document.getElementById('admin-username')?.value.trim();
  const password = document.getElementById('admin-password')?.value;
  const errorDiv = document.getElementById('admin-login-error');
  const btn      = document.getElementById('admin-login-btn');

  if (errorDiv) errorDiv.style.display = 'none';

  if (!username || !password) {
    if (errorDiv) { errorDiv.textContent = 'Please enter username and password.'; errorDiv.style.display = 'block'; }
    return;
  }

  if (btn) { btn.textContent = 'Logging in…'; btn.disabled = true; }

  try {
    const resp = await fetch(`${API_ENDPOINT}?action=login`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ username, password }),
    });
    const json = await resp.json();

    if (json.ok !== true) throw new Error(json?.error || 'Login failed');
    if (json.user?.role !== 'admin') throw new Error('This account does not have admin access.');

    // Mark session in sessionStorage so refresh survives without re-login
    sessionStorage.setItem('admin_logged_in', 'true');
    sessionStorage.setItem('admin_user', JSON.stringify(json.user));

    showLoginPanel(false);
    setAdminDate();
    await refreshAll();
    restoreAdminTabFromStorage();
    showToast(`Welcome, ${json.user.name || 'Admin'}!`, 'success');

  } catch (e) {
    console.error('Admin login error:', e);
    if (errorDiv) { errorDiv.textContent = e.message || 'Login failed. Check your credentials.'; errorDiv.style.display = 'block'; }
    if (btn) { btn.textContent = 'Login to Admin Panel →'; btn.disabled = false; }
  }
}

function showLoginPanel(show) {
  const loginDiv = document.getElementById('admin-login');
  const panelDiv = document.getElementById('admin-panel');
  if (loginDiv) loginDiv.style.display = show ? 'flex' : 'none';
  if (panelDiv) panelDiv.style.display = show ? 'none' : 'block';
}

function adminLogout() {
  sessionStorage.removeItem('admin_logged_in');
  sessionStorage.removeItem('admin_user');
  showLoginPanel(true);
  // Also tell the server to clear the session
  fetch(`${API_ENDPOINT}?action=logout`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' }).catch(() => {});
}

// =============================================
// CHECK AUTHENTICATION ON PAGE LOAD
// =============================================
async function checkAdminAuth() {
  // Check if we already have an active session in sessionStorage
  if (sessionStorage.getItem('admin_logged_in') === 'true') {
    // Verify the server session is still alive
    try {
      await apiCall('admin_users', { q: '' });
      // Session valid — show panel and load data
      showLoginPanel(false);
      setAdminDate();
      await refreshAll();
      restoreAdminTabFromStorage();
      return true;
    } catch (e) {
      // Session expired on server side — clear storage, show login
      sessionStorage.removeItem('admin_logged_in');
      sessionStorage.removeItem('admin_user');
    }
  }
  // Not logged in — show login form
  showLoginPanel(true);
  return false;
}

// =============================================
// MANUAL ADMIN REFRESH
// =============================================
async function manualAdminRefresh() {
  showToast('Refreshing admin data...', 'info');
  await refreshAll();
  showToast('Admin data refreshed!', 'success');
}

// =============================================
// REFRESH ALL DATA
// =============================================
async function refreshAll() {
  try {
    showToast('Loading admin data...', 'info');
    
    const [u, a, t] = await Promise.all([
      apiCall('admin_users', { q: '' }),
      apiCall('admin_ads'),
      apiCall('admin_transactions', { filter: 'all' }),
    ]);
    
    USERS = u.users || [];
    ADS = a.ads || [];
    TXNS = t.transactions || [];

    console.log('Admin data refreshed:', { 
      users: USERS.length, 
      ads: ADS.length, 
      txns: TXNS.length
    });

    computeStats();
    renderUsers();
    renderAds();
    renderTxns();
    fetchIpLogs();
    renderRecentSignups();
    renderPendingWithdrawals();
    renderAnalytics();
    
    showToast(`Refreshed: ${USERS.length} users, ${ADS.length} apps, ${TXNS.length} transactions`, 'success');
    
  } catch (e) {
    console.error('Refresh error:', e);
    showToast(e.message || 'Failed to refresh data', 'error');
    
    if ((e.message || '').toLowerCase().includes('forbidden') || 
        (e.message || '').toLowerCase().includes('not authenticated')) {
      // Session expired — clear storage and show login form
      sessionStorage.removeItem('admin_logged_in');
      sessionStorage.removeItem('admin_user');
      showLoginPanel(true);
    }
  }
}

// =============================================
// COMPUTE STATS
// =============================================
function computeStats() {
  const totalUsers = USERS.filter(u => u.role !== 'admin').length;
  const totalAdsWatched = USERS.reduce((sum, u) => sum + (u.adsWatched || 0), 0);
  const totalPaid = TXNS.filter(t => t.type === 'withdrawal' && t.status === 'completed').reduce((sum, t) => sum + t.amount, 0);
  const revenue = TXNS.filter(t => t.type === 'deposit' && t.status === 'completed').reduce((sum, t) => sum + t.amount, 0);

  const aTotalUsers = document.getElementById('a-total-users');
  const aTotalAds = document.getElementById('a-total-ads');
  const aTotalPaid = document.getElementById('a-total-paid');
  const aPlatformRev = document.getElementById('a-platform-rev');
  
  if (aTotalUsers) aTotalUsers.textContent = totalUsers;
  if (aTotalAds) aTotalAds.textContent = totalAdsWatched;
  if (aTotalPaid) aTotalPaid.textContent = `$${totalPaid.toFixed(2)}`;
  if (aPlatformRev) aPlatformRev.textContent = `$${revenue.toFixed(2)}`;
}

// =============================================
// RENDER USERS TABLE
// =============================================
function renderUsers() {
  const tbody = document.getElementById('admin-users-tbody');
  if (!tbody) return;
  
  const searchTerm = document.getElementById('admin-user-search')?.value || '';
  const q = searchTerm.toLowerCase().trim();
  
  const filteredUsers = USERS.filter(u =>
    (!q || (u.name || '').toLowerCase().includes(q) || 
     (u.email || '').toLowerCase().includes(q) ||
     (u.phone || '').toLowerCase().includes(q))
  );

  if (filteredUsers.length === 0) {
    tbody.innerHTML = '<tr><td colspan="6" style="color:var(--text3);text-align:center;padding:24px">No users found</td></tr>';
    return;
  }

  tbody.innerHTML = filteredUsers.map(u => {
    const cs = u.creditScore ?? 100;
    const csColor = cs >= 90 ? '#10b981' : cs >= 75 ? '#3b82f6' : cs >= 55 ? '#f59e0b' : cs >= 35 ? '#f97316' : '#ef4444';
    const csLabel = cs >= 90 ? 'Excellent' : cs >= 75 ? 'Good' : cs >= 55 ? 'Fair' : cs >= 35 ? 'Poor' : 'Critical';
    const hasPending = (u.pendingBalance || 0) > 0;
    return `
    <tr>
      <td style="min-width:160px">
        <div style="display:flex;align-items:center;gap:8px">
          <div class="user-avatar-sm" style="background:var(--grad);flex-shrink:0">${(u.name || 'U').charAt(0)}</div>
          <div>
            <div style="font-weight:600;font-size:0.85rem">${escapeHtml(u.name || 'Unknown')}</div>
            <div style="font-size:0.7rem;color:var(--text3)">ID: ${u.id}</div>
            <div style="font-size:0.7rem;color:var(--text3)">${escapeHtml(u.email || '-')}</div>
            <div style="font-size:0.68rem;color:var(--text3);margin-top:1px">${escapeHtml(u.phone || '')}</div>
          </div>
        </div>
      </td>
      <td style="min-width:110px">
        <div style="color:var(--accent);font-weight:700">$${Number(u.balance || 0).toFixed(2)}</div>
        ${hasPending ? `<div style="color:#f59e0b;font-size:0.72rem;margin-top:2px">⏳ $${Number(u.pendingBalance).toFixed(2)}</div>` : ''}
      </td>
      <td style="min-width:90px">
        <div style="font-weight:700;color:${csColor}">${cs}</div>
        <div style="font-size:0.68rem;color:${csColor}">${csLabel}</div>
      </td>
      <td style="min-width:120px">
        <div style="font-family:monospace;font-size:0.75rem;color:var(--accent)">${u.lastIp || '—'}</div>
        <div style="font-size:0.65rem;color:var(--text3);margin-top:2px">last seen</div>
      </td>
      <td style="text-align:center;min-width:60px">
        <div style="font-weight:600">${u.todayUploads ?? 0}</div>
        <div style="font-size:0.68rem;color:var(--text3)">uploads</div>
      </td>
      <td style="min-width:70px">
        <span class="badge ${u.status === 'active' ? 'badge-green' : 'badge-red'}">${u.status}</span>
        <div style="font-size:0.68rem;color:var(--text3);margin-top:3px;font-family:monospace">${u.invitation_code || ''}</div>
      </td>
      <td style="min-width:160px">
        <div class="user-actions-grid">
          <button class="btn-sm" onclick="editUserDetails(${u.id})" title="Edit user details">✏️ Edit</button>
          <button class="btn-sm" onclick="openResetModal(${u.id}, '${escapeHtml(u.name)}')">🔑 Reset PW</button>
          <button class="btn-sm" onclick="adjustBalance(${u.id}, 'add')" style="color:#10b981;border-color:rgba(16,185,129,0.3)">➕ Funds</button>
          <button class="btn-sm" onclick="adjustBalance(${u.id}, 'deduct')" style="color:var(--red);border-color:rgba(239,68,68,0.3)">➖ Funds</button>
          <button class="btn-sm" onclick="editUserTier(${u.id}, '${u.tier}')">🏅 Tier</button>
          <button class="btn-sm" onclick="editCreditScore(${u.id}, '${escapeHtml(u.name || '')}', ${u.creditScore ?? 100})">📊 Score</button>
          <button class="btn-sm" onclick="resetUserUploads(${u.id})">🔄 Uploads</button>
          <button class="btn-sm" onclick="openConsecutiveOrderModal(${u.id}, '${escapeHtml(u.name || '')}')">📋 Orders</button>
          <button class="btn-sm ${u.status === 'active' ? 'btn-sm-danger' : ''}" onclick="toggleUserStatus(${u.id})" style="${u.status === 'active' ? '' : 'color:#10b981;border-color:rgba(16,185,129,0.3)'}">
            ${u.status === 'active' ? '🚫 Suspend' : '✅ Activate'}
          </button>
        </div>
      </td>
    </tr>`;
  }).join('');
}

// =============================================
// RENDER ADS TABLE
// =============================================
function renderAds() {
  const tbody = document.getElementById('admin-ads-tbody');
  if (!tbody) return;
  
  if (ADS.length === 0) {
    tbody.innerHTML = '<tr><td colspan="8" style="color:var(--text3);text-align:center">No apps found</td></tr>';
    return;
  }
  
  tbody.innerHTML = ADS.map(a => {
    const value = a.value || 0;
    const starterComm = value * 0.01;
    const regularComm = value * 0.015;
    const proComm = value * 0.02;
    
    const iconHtml = a.icon_url ? `<img src="${a.icon_url}" style="width: 32px; height: 32px; object-fit: contain; border-radius: 8px;">` : (a.icon || '📱');
    
    return `
      <tr>
        <td><div style="display:flex;align-items:center;gap:8px"><div style="font-size:1.5rem">${iconHtml}</div> <strong>${escapeHtml(a.name)}</strong></div></td>
        <td>${escapeHtml(a.category)}</td>
        <td style="color:var(--green)">$${value.toFixed(2)}</td>
        <td style="font-size:0.75rem">
          Starter: $${starterComm.toFixed(2)} (1%)<br>
          Regular: $${regularComm.toFixed(2)} (1.5%)<br>
          Pro/Premium: $${proComm.toFixed(2)} (2%)
        </td>
        <td style="color:var(--accent)">$${(value * 1.01).toFixed(2)} - $${(value * 1.02).toFixed(2)}</td>
        <td>${a.views || 0}</td>
        <td><span class="badge ${a.status === 'active' ? 'badge-green' : 'badge-orange'}">${a.status}</span></td>
        <td>
          <button class="btn-sm" onclick="openEditAdModal(${a.id}, ${a.value})">✏️ Edit</button>
          <button class="btn-sm" onclick="toggleAdStatus(${a.id})" style="margin-left:4px">${a.status === 'active' ? 'Pause' : 'Activate'}</button>
          <button class="btn-sm btn-sm-danger" onclick="deleteAd(${a.id})" style="margin-left:4px">Delete</button>
        </td>
      </tr>
    `;
  }).join('');
}

// =============================================
// RENDER TRANSACTIONS
// =============================================
function renderTxns() {
  const tbody = document.getElementById('admin-txn-tbody');
  if (!tbody) return;
  
  let filteredTxns = TXNS;
  if (txnFilter !== 'all') {
    filteredTxns = TXNS.filter(t => t.type === txnFilter || t.status === txnFilter);
  }
  
  const rows = filteredTxns.slice().reverse();
  
  if (rows.length === 0) {
    tbody.innerHTML = '<tr><td colspan="8" style="color:var(--text3);text-align:center">No transactions</td></tr>';
    return;
  }
  
  tbody.innerHTML = rows.map(t => {
    const user = USERS.find(u => u.id === t.userId);
    
    let walletInfo = '';
    let fullName = '';
    if (t.type === 'withdrawal' && t.desc) {
      const desc = t.desc;
      const matches = desc.match(/(ERC20|TRC20)\s+Transfer\s+-\s+([^-]+)\s+-\s+(.+)$/);
      if (matches) {
        const method = matches[1];
        fullName = matches[2].trim();
        walletInfo = matches[3].trim();
      } else {
        walletInfo = desc;
      }
    }
    
    return `
      <tr>
        <td style="color:var(--text3);font-size:0.8rem">${t.id}</td>
        <td>
          <div><strong>${user?.name || 'Unknown'}</strong></div>
          ${fullName ? `<div style="font-size:0.7rem;color:var(--text3)">${escapeHtml(fullName)}</div>` : ''}
        </td>
        <td><span class="badge ${t.type === 'earning' ? 'badge-blue' : t.type === 'deposit' ? 'badge-green' : 'badge-orange'}">${t.type}</span></td>
        <td style="color:${t.type === 'withdrawal' ? 'var(--red)' : 'var(--green)'}">${t.type === 'withdrawal' ? '-' : '+'}$${Number(t.amount).toFixed(2)}</td>
        <td>
          <div>${t.method || ''}</div>
          ${walletInfo ? `<div style="font-size:0.7rem;color:var(--text3);word-break:break-all;" title="${escapeHtml(walletInfo)}">📱 ${escapeHtml(walletInfo.substring(0, 30))}${walletInfo.length > 30 ? '...' : ''}</div>` : ''}
        </td>
        <td>${t.date || ''}</td>
        <td><span class="badge ${t.status === 'completed' ? 'badge-green' : t.status === 'rejected' ? 'badge-red' : 'badge-orange'}">${t.status}</span></td>
        <td>
          ${t.status === 'pending' ? `<button class="btn-approve" onclick="approveTxn('${t.id}')">Approve</button><button class="btn-reject" style="margin-left:4px" onclick="rejectTxn('${t.id}')">Reject</button>` : '—'}
        </td>
      </tr>
    `;
  }).join('');
}

// =============================================
// RENDER RECENT SIGNUPS
// =============================================
function renderRecentSignups() {
  const container = document.getElementById('admin-recent-users');
  if (!container) return;
  
  const recentUsers = [...USERS]
    .filter(u => u.role !== 'admin')
    .sort((a, b) => new Date(b.joined) - new Date(a.joined))
    .slice(0, 5);
  
  if (recentUsers.length === 0) {
    container.innerHTML = '<div class="mini-user">No recent signups</div>';
    return;
  }
  
  container.innerHTML = recentUsers.map(u => `
    <div class="mini-user">
      <div class="mini-user-av">${(u.name || 'U').charAt(0)}</div>
      <div class="mini-user-info">
        <div><strong>${escapeHtml(u.name)}</strong></div>
        <div class="mini-user-email">${escapeHtml(u.email || u.phone || 'No contact')}</div>
      </div>
      <div class="mini-user-time">${u.joined || 'Recent'}</div>
    </div>
  `).join('');
}

// =============================================
// RENDER PENDING WITHDRAWALS
// =============================================
function renderPendingWithdrawals() {
  const container = document.getElementById('admin-pending');
  if (!container) return;
  
  const pendingTxns = TXNS.filter(t => t.type === 'withdrawal' && t.status === 'pending');
  
  if (pendingTxns.length === 0) {
    container.innerHTML = '<div class="pending-item">No pending withdrawals</div>';
    return;
  }
  
  container.innerHTML = pendingTxns.map(t => {
    const user = USERS.find(u => u.id === t.userId);
    
    let walletShort = '';
    if (t.desc) {
      const matches = t.desc.match(/(ERC20|TRC20)\s+Transfer\s+-\s+([^-]+)\s+-\s+(.+)$/);
      if (matches) {
        walletShort = matches[3].substring(0, 12) + '...';
      }
    }
    
    return `
      <div class="pending-item">
        <div class="pending-name">
          <strong>${user?.name || 'Unknown'}</strong><br>
          <span style="font-size:0.7rem">${t.method || 'Bank Transfer'}</span>
          ${walletShort ? `<br><span style="font-size:0.65rem;color:var(--text3)">📱 ${walletShort}</span>` : ''}
        </div>
        <div class="pending-amount">$${t.amount.toFixed(2)}</div>
        <div class="pending-actions">
          <button class="btn-approve" onclick="approveTxn('${t.id}')">✓ Approve</button>
          <button class="btn-reject" onclick="rejectTxn('${t.id}')">✗ Reject</button>
        </div>
      </div>
    `;
  }).join('');
}

// =============================================
// RENDER ANALYTICS
// =============================================
function renderAnalytics() {
  const today = new Date().toISOString().split('T')[0];
  const todayEarnings = TXNS.filter(t => 
    t.type === 'earning' && 
    t.status === 'completed' && 
    t.date?.startsWith(today)
  ).reduce((sum, t) => sum + t.amount, 0);
  
  const weekAgo = new Date();
  weekAgo.setDate(weekAgo.getDate() - 7);
  const weekEarnings = TXNS.filter(t => 
    t.type === 'earning' && 
    t.status === 'completed' && 
    new Date(t.date) >= weekAgo
  ).reduce((sum, t) => sum + t.amount, 0);
  
  const activeUsers = USERS.filter(u => {
    const todayUploads = TXNS.filter(t => 
      t.userId === u.id && 
      t.type === 'earning' && 
      t.date?.startsWith(today)
    ).length;
    return todayUploads > 0;
  }).length;
  
  const aTodayEarn = document.getElementById('a-today-earn');
  const aWeekEarn = document.getElementById('a-week-earn');
  const aActiveUsers = document.getElementById('a-active-users');
  
  if (aTodayEarn) aTodayEarn.textContent = `$${todayEarnings.toFixed(2)}`;
  if (aWeekEarn) aWeekEarn.textContent = `$${weekEarnings.toFixed(2)}`;
  if (aActiveUsers) aActiveUsers.textContent = activeUsers;
  
  // Top Earning Users
  const topEarners = [...USERS]
    .filter(u => u.role !== 'admin')
    .sort((a, b) => b.totalEarned - a.totalEarned)
    .slice(0, 5);
  
  const topEarnersEl = document.getElementById('top-earners');
  if (topEarnersEl) {
    if (topEarners.length === 0) {
      topEarnersEl.innerHTML = '<div class="top-item">No data</div>';
    } else {
      topEarnersEl.innerHTML = topEarners.map((u, i) => `
        <div class="top-item">
          <div class="top-rank">${i === 0 ? '🥇' : i === 1 ? '🥈' : i === 2 ? '🥉' : `#${i+1}`}</div>
          <div class="top-name">${escapeHtml(u.name)}</div>
          <div class="top-val">$${u.totalEarned.toFixed(2)}</div>
        </div>
      `).join('');
    }
  }
  
  // Top Performing Apps
  const topApps = [...ADS]
    .sort((a, b) => (b.views || 0) - (a.views || 0))
    .slice(0, 5);
  
  const topAppsEl = document.getElementById('top-ads');
  if (topAppsEl) {
    if (topApps.length === 0) {
      topAppsEl.innerHTML = '<div class="top-item">No data</div>';
    } else {
      topAppsEl.innerHTML = topApps.map((a, i) => `
        <div class="top-item">
          <div class="top-rank">${i === 0 ? '🏆' : i === 1 ? '🥈' : i === 2 ? '🥉' : `${i+1}`}</div>
          <div class="top-name">${a.icon || '📱'} ${escapeHtml(a.name)}</div>
          <div class="top-val">${a.views || 0} uploads</div>
        </div>
      `).join('');
    }
  }
}

// =============================================
// SEARCH USERS
// =============================================
function searchUsers(query) {
  renderUsers();
}

// =============================================
// FILTER TRANSACTIONS
// =============================================
function filterTxns(filter, btn) {
  txnFilter = filter;
  const filterBtns = document.querySelectorAll('#atab-transactions .filter-btn');
  filterBtns.forEach(b => b.classList.remove('active'));
  if (btn) btn.classList.add('active');
  renderTxns();
}

// =============================================
// USER MANAGEMENT FUNCTIONS
// =============================================
async function createNewUser() {
  const username = document.getElementById('new-username')?.value.trim();
  const password = document.getElementById('new-password')?.value;
  const withdrawPassword = document.getElementById('new-withdraw-password')?.value;
  const tier = document.getElementById('new-tier')?.value;
  const email = document.getElementById('new-email')?.value.trim();
  const phone = document.getElementById('new-phone')?.value.trim();
  
  if (!username || !password || !withdrawPassword) {
    showToast('Username, password, and withdraw password are required', 'error');
    return;
  }
  
  if (password.length < 4) {
    showToast('Password must be at least 4 characters', 'error');
    return;
  }
  
  if (withdrawPassword.length < 4) {
    showToast('Withdraw password must be at least 4 characters', 'error');
    return;
  }
  
  try {
    showToast('Creating user...', 'info');
    await apiCall('admin_create_user', {
      username,
      password,
      withdraw_password: withdrawPassword,
      tier,
      email: email || '',
      phone: phone || ''
    });
    
    closeAddUserModal();
    await refreshAll();
    showToast('User created successfully!', 'success');
    
  } catch (e) {
    showToast(e.message || 'Failed to create user', 'error');
  }
}

async function editUserDetails(userId) {
  const user = USERS.find(u => u.id === userId);
  if (!user) return;
  
  const newName = prompt('Enter new username:', user.name);
  if (newName === null) return;
  
  const newEmail = prompt('Enter new email:', user.email || '');
  const newPhone = prompt('Enter new phone:', user.phone || '');
  const newPassword = prompt('Enter new password (leave blank to keep current):');
  const newWithdrawPassword = prompt('Enter new withdraw password (leave blank to keep current):');
  const newTier = prompt('Enter new tier (Starter/Regular/Pro Earner/Premium):', user.tier);
  
  const updates = {};
  if (newName && newName !== user.name) updates.name = newName;
  if (newEmail !== undefined && newEmail !== user.email) updates.email = newEmail;
  if (newPhone !== undefined && newPhone !== user.phone) updates.phone = newPhone;
  if (newPassword && newPassword.trim()) updates.password = newPassword;
  if (newWithdrawPassword && newWithdrawPassword.trim()) updates.withdraw_password = newWithdrawPassword;
  if (newTier && ['Starter', 'Regular', 'Pro Earner', 'Premium'].includes(newTier) && newTier !== user.tier) {
    updates.tier = newTier;
  }
  
  if (Object.keys(updates).length === 0) {
    showToast('No changes made', 'info');
    return;
  }
  
  updates.userId = userId;
  
  try {
    showToast('Updating user...', 'info');
    await apiCall('admin_update_user_full', updates);
    await refreshAll();
    showToast('User updated successfully!', 'success');
  } catch (e) {
    showToast(e.message || 'Failed to update user', 'error');
  }
}

async function adjustBalance(userId, action) {
  const user = USERS.find(u => u.id === userId);
  if (!user) return;
  
  const amount = parseFloat(prompt(`${action === 'add' ? 'Add' : 'Deduct'} amount for ${user.name}:`, '0'));
  if (isNaN(amount) || amount <= 0) {
    showToast('Please enter a valid amount', 'error');
    return;
  }
  
  const reason = prompt('Reason for this adjustment:', 'Admin adjustment');
  if (reason === null) return;
  
  try {
    showToast('Adjusting balance...', 'info');
    await apiCall('admin_adjust_balance', {
      userId,
      amount,
      action,
      reason: reason || 'Admin adjustment'
    });
    await refreshAll();
    showToast(`Successfully ${action === 'add' ? 'added' : 'deducted'} $${amount.toFixed(2)}`, 'success');
  } catch (e) {
    showToast(e.message || 'Failed to adjust balance', 'error');
  }
}

async function resetUserUploads(userId) {
  const user = USERS.find(u => u.id === userId);
  if (!user) return;
  
  if (!confirm(`Are you sure you want to reset ${user.name}'s daily upload count to zero? This will allow them to upload more apps today.`)) return;
  
  try {
    showToast('Resetting uploads...', 'info');
    const resp = await apiCall('admin_reset_uploads', { userId });
    await refreshAll();
    showToast(`${user.name}'s uploads have been reset! ${resp.deletedCount} uploads cleared.`, 'success');
  } catch (e) {
    showToast(e.message || 'Failed to reset uploads', 'error');
  }
}

async function toggleUserStatus(userId) {
  try {
    showToast('Toggling user status...', 'info');
    await apiCall('admin_toggle_user_status', { user_id: userId });
    await refreshAll();
    showToast('User status updated', 'success');
  } catch (e) {
    showToast(e.message || 'Failed to update user status', 'error');
  }
}

function openResetModal(userId, userName) {
  selectedUserId = userId;
  const modal = document.getElementById('reset-pass-modal');
  const userIdInput = document.getElementById('reset-pass-userid');
  if (userIdInput) userIdInput.value = `${userName} (ID: ${userId})`;
  if (modal) modal.style.display = 'flex';
}

function closeResetPassModal() {
  const modal = document.getElementById('reset-pass-modal');
  if (modal) modal.style.display = 'none';
  selectedUserId = null;
  const passInput = document.getElementById('reset-pass-new');
  if (passInput) passInput.value = '';
}

async function editCreditScore(userId, userName, currentScore) {
  const input = prompt(`Set credit score for ${userName} (0–100):\nCurrent score: ${currentScore}`, currentScore);
  if (input === null) return;
  const score = parseInt(input, 10);
  if (isNaN(score) || score < 0 || score > 100) {
    showToast('Please enter a number between 0 and 100', 'error');
    return;
  }
  try {
    showToast('Updating credit score...', 'info');
    await apiCall('admin_update_user_full', { userId, credit_score: score });
    await refreshAll();
    showToast(`Credit score updated to ${score} for ${userName}`, 'success');
  } catch (e) {
    showToast(e.message || 'Failed to update credit score', 'error');
  }
}


async function submitResetPassword() {
  const pass = (document.getElementById('reset-pass-new')?.value || '').trim();
  const type = document.getElementById('reset-pass-type')?.value || 'login';
  if (!selectedUserId) return showToast('No user selected', 'error');
  if (pass.length < 4) return showToast('Password must be at least 4 characters', 'error');

  try {
    showToast('Resetting password...', 'info');
    await apiCall('admin_reset_user_password', { user_id: selectedUserId, new_password: pass, type });
    closeResetPassModal();
    await refreshAll();
    showToast(`${type === 'withdraw' ? 'Withdrawal' : 'Login'} password reset successfully`, 'success');
  } catch (e) {
    showToast(e.message || 'Password reset failed', 'error');
  }
}

let editTierUserId = null;

function editUserTier(userId, currentTier) {
  editTierUserId = userId;
  const user = USERS.find(u => u.id === userId);
  const label = document.getElementById('edit-tier-user-label');
  if (label) label.textContent = `User: ${user?.name || 'ID ' + userId} — Current tier: ${currentTier}`;
  const sel = document.getElementById('edit-tier-select');
  if (sel) sel.value = currentTier;
  document.getElementById('edit-tier-modal').style.display = 'flex';
}

function closeEditTierModal() {
  document.getElementById('edit-tier-modal').style.display = 'none';
  editTierUserId = null;
}

async function submitEditTier() {
  if (!editTierUserId) return;
  const tier = document.getElementById('edit-tier-select')?.value;
  if (!tier) return showToast('Please select a tier', 'error');
  await updateUserTier(editTierUserId, tier);
  closeEditTierModal();
}

async function updateUserTier(userId, newTier) {
  try {
    showToast('Updating tier...', 'info');
    await apiCall('admin_update_user_full', { userId: userId, tier: String(newTier).trim() });
    await refreshAll();
    showToast(`User tier updated to ${newTier}`, 'success');
  } catch (e) {
    showToast(e.message || 'Failed to update tier', 'error');
  }
}

// =============================================
// AD MANAGEMENT
// =============================================
function openAddAdModal() {
  const modal = document.getElementById('add-ad-modal');
  if (modal) modal.style.display = 'flex';
}

function closeAddAdModal() {
  const modal = document.getElementById('add-ad-modal');
  if (modal) modal.style.display = 'none';
  const nameInput = document.getElementById('new-ad-name');
  const valueInput = document.getElementById('new-ad-value');
  const iconInput = document.getElementById('new-ad-icon');
  if (nameInput) nameInput.value = '';
  if (valueInput) valueInput.value = '';
  if (iconInput) iconInput.value = '';
}

async function addNewAd() {
  const name = document.getElementById('new-ad-name')?.value.trim();
  const category = document.getElementById('new-ad-cat')?.value;
  const value = parseFloat(document.getElementById('new-ad-value')?.value || '0');
  const icon = document.getElementById('new-ad-icon')?.value.trim() || '📱';

  if (!name || !value || value <= 0) {
    showToast('Fill in app name and value (minimum $0.01)', 'error');
    return;
  }

  try {
    showToast('Adding app...', 'info');
    await apiCall('admin_add_ad', { name, category, value, icon_emoji: icon });
    closeAddAdModal();
    await refreshAll();
    showToast('App added successfully', 'success');
  } catch (e) {
    showToast(e.message || 'Failed to add app', 'error');
  }
}

window.openEditAdModal = function(adId, currentValue) {
  document.getElementById('edit-ad-id').value = adId;
  document.getElementById('edit-ad-value').value = Number(currentValue).toFixed(2);
  document.getElementById('edit-ad-modal').style.display = 'flex';
};
window.closeEditAdModal = function() {
  document.getElementById('edit-ad-modal').style.display = 'none';
};
window.saveEditAd = async function() {
  const adId  = parseInt(document.getElementById('edit-ad-id')?.value || '0');
  const value = parseFloat(document.getElementById('edit-ad-value')?.value || '0');
  if (!adId) return showToast('Invalid app', 'error');
  if (!value || value <= 0) return showToast('Enter a value greater than 0', 'error');
  try {
    await apiCall('admin_update_ad', { ad_id: adId, value });
    closeEditAdModal();
    await refreshAll();
    showToast('App value updated!', 'success');
  } catch(e) { showToast(e.message || 'Failed to update', 'error'); }
};

async function toggleAdStatus(adId) {
  try {
    showToast('Updating app status...', 'info');
    await apiCall('admin_toggle_ad_status', { ad_id: adId });
    await refreshAll();
    showToast('App status updated', 'success');
  } catch (e) {
    showToast(e.message || 'Failed to update app', 'error');
  }
}

async function deleteAd(adId) {
  if (!confirm('Are you sure you want to delete this app? This action cannot be undone.')) return;
  // Optimistic UI: remove from local array and re-render immediately (no waiting)
  const idx = ADS.findIndex(a => a.id === adId);
  if (idx !== -1) ADS.splice(idx, 1);
  renderAds();
  try {
    await apiCall('admin_delete_ad', { adId: adId });
    showToast('App deleted', 'success');
  } catch (e) {
    // Rollback on failure: reload full data from server
    showToast(e.message || 'Failed to delete app', 'error');
    await refreshAll();
  }
}

// =============================================
// TRANSACTION MANAGEMENT
// =============================================
async function approveTxn(txnCode) {
  try {
    showToast('Approving transaction...', 'info');
    await apiCall('admin_approve_txn', { txn_code: txnCode });
    await refreshAll();
    showToast('Transaction approved', 'success');
  } catch (e) {
    showToast(e.message || 'Failed to approve transaction', 'error');
  }
}

async function rejectTxn(txnCode) {
  if (!confirm('Are you sure you want to reject this transaction?')) return;
  try {
    showToast('Rejecting transaction...', 'info');
    await apiCall('admin_reject_txn', { txn_code: txnCode });
    await refreshAll();
    showToast('Transaction rejected', 'success');
  } catch (e) {
    showToast(e.message || 'Failed to reject transaction', 'error');
  }
}

// =============================================
// IP LOGS
// =============================================
async function fetchIpLogs() {
  try {
    const resp = await apiCall('admin_ip_logs');
    IPLOGS = resp.logs || [];
    renderIpLogs();
  } catch (e) {
    console.log('IP logs fetch failed', e.message);
  }
}

function renderIpLogs() {
  const tbody = document.getElementById('ip-logs-tbody');
  if (!tbody) return;
  
  if (IPLOGS.length === 0) {
    tbody.innerHTML = '<tr><td colspan="4" style="color:var(--text3);text-align:center">No IP logs</td></tr>';
    return;
  }
  
  tbody.innerHTML = IPLOGS.slice(0, 20).map(l => `
    <tr>
      <td style="font-family: monospace; font-size: 0.85rem; color: var(--accent);">${l.ip || 'N/A'}</td>
      <td>${escapeHtml(l.user_name || 'N/A')}</td>
      <td><span class="badge badge-blue">${l.action || 'unknown'}</span></td>
      <td>${l.created_at || l.timestamp || ''}</td>
    </tr>
  `).join('');
}

// =============================================
// ADD USER MODAL
// =============================================
function openAddUserModal() {
  const modal = document.getElementById('add-user-modal');
  if (modal) modal.style.display = 'flex';
}

function closeAddUserModal() {
  const modal = document.getElementById('add-user-modal');
  if (modal) modal.style.display = 'none';
  const usernameInput = document.getElementById('new-username');
  const passwordInput = document.getElementById('new-password');
  const withdrawPassInput = document.getElementById('new-withdraw-password');
  const tierSelect = document.getElementById('new-tier');
  const emailInput = document.getElementById('new-email');
  const phoneInput = document.getElementById('new-phone');
  if (usernameInput) usernameInput.value = '';
  if (passwordInput) passwordInput.value = '';
  if (withdrawPassInput) withdrawPassInput.value = '';
  if (tierSelect) tierSelect.value = 'Starter';
  if (emailInput) emailInput.value = '';
  if (phoneInput) phoneInput.value = '';
}

// =============================================
// ADMIN TAB NAVIGATION
// =============================================
function showAdminTab(tab) {
  currentAdminTab = tab;
  if (ADMIN_TAB_IDS.includes(tab)) {
    localStorage.setItem(ADMIN_TAB_STORAGE_KEY, tab);
  }

  document.querySelectorAll('.admin-tab').forEach(t => t.classList.remove('active'));
  
  const targetTab = document.getElementById('atab-' + tab);
  if (targetTab) targetTab.classList.add('active');
  
  document.querySelectorAll('.admin-sidebar .nav-item').forEach(item => {
    item.classList.remove('active');
    const onclickAttr = item.getAttribute('onclick');
    if (onclickAttr && onclickAttr.includes(`'${tab}'`)) {
      item.classList.add('active');
    }
  });
  
  if (tab === 'users') renderUsers();
  if (tab === 'ads-mgmt') { seedExtraAppsIfNeeded(); renderAds(); }
  if (tab === 'transactions') renderTxns();
  if (tab === 'analytics') renderAnalytics();
  if (tab === 'ip-logs') fetchIpLogs();
  if (tab === 'settings') { loadSettings(); loadSpecialApps(); }

  // Sync mobile tab nav active state
  document.querySelectorAll('.admin-tab-nav button').forEach(btn => {
    const onclick = btn.getAttribute('onclick') || '';
    if (onclick.includes("'" + tab + "'")) btn.classList.add('active');
    else btn.classList.remove('active');
  });
}

// =============================================
// LOGOUT
// =============================================
async function logout() {
  if (confirm('Are you sure you want to logout from admin panel?')) {
    try { 
      await apiCall('logout'); 
    } catch (e) {}
    
    // Clear session storage
    sessionStorage.removeItem('admin_logged_in');
    sessionStorage.removeItem('admin_user');
    localStorage.removeItem(ADMIN_TAB_STORAGE_KEY);

    // Show login form
    document.getElementById('admin-login').style.display = 'flex';
    document.getElementById('admin-panel').style.display = 'none';
    
    // Reset form fields
    const usernameInput = document.getElementById('admin-username');
    const passwordInput = document.getElementById('admin-password');
    if (usernameInput) usernameInput.value = 'Admin';
    if (passwordInput) passwordInput.value = '12345678';
    
    showToast('Logged out successfully', 'success');
  }
}

// =============================================
// TOAST NOTIFICATION
// =============================================
let toastTimer;
function showToast(msg, type = 'info') {
  const toast = document.getElementById('toast');
  if (!toast) return;
  toast.textContent = type === 'success' ? '✅ ' + msg : type === 'error' ? '❌ ' + msg : 'ℹ️ ' + msg;
  toast.className = 'toast show ' + type;
  if (toastTimer) clearTimeout(toastTimer);
  toastTimer = setTimeout(() => toast.classList.remove('show'), 3500);
}

// =============================================
// HELPER FUNCTIONS
// =============================================
function escapeHtml(str) {
  if (!str) return '';
  return str
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function setAdminDate() {
  const dateEl = document.getElementById('admin-date');
  if (dateEl) {
    dateEl.textContent = new Date().toLocaleDateString('en-US', { 
      weekday: 'long', 
      year: 'numeric', 
      month: 'long', 
      day: 'numeric' 
    });
  }
}

// =============================================
// SETTINGS
// =============================================
async function loadSettings() {
  try {
    const resp = await apiCall('get_settings');
    const el = document.getElementById('setting-telegram');
    if (el) el.value = resp.settings?.telegram_username || '';
  } catch(e) { console.warn('loadSettings failed', e); }
}

window.saveSettings = async function() {
  const username = (document.getElementById('setting-telegram')?.value || '').trim().replace(/^@/, '');
  const msgEl = document.getElementById('settings-msg');
  try {
    await apiCall('admin_save_settings', { telegram_username: username });
    if (msgEl) { msgEl.textContent = '✅ Settings saved!'; msgEl.style.color = 'var(--green,#22c55e)'; msgEl.style.display = 'block'; setTimeout(() => msgEl.style.display='none', 3000); }
  } catch(e) {
    if (msgEl) { msgEl.textContent = '❌ ' + (e.message||'Save failed'); msgEl.style.color = 'var(--red,#ef4444)'; msgEl.style.display = 'block'; }
  }
};

// =============================================
// SPECIAL APPS
// =============================================
let SPECIAL_APPS = [];

async function loadSpecialApps() {
  try {
    // Seed 50 built-in apps on first load (API only seeds if table is empty)
    await apiCall('admin_seed_special_apps');
    const resp = await apiCall('admin_get_special_apps');
    SPECIAL_APPS = resp.apps || [];
    renderSpecialApps();
  } catch(e) { console.warn('loadSpecialApps failed', e); }
}

function renderSpecialApps() {
  const tbody = document.getElementById('special-apps-tbody');
  if (!tbody) return;
  if (!SPECIAL_APPS.length) {
    tbody.innerHTML = '<tr><td colspan="4" style="color:var(--text3);text-align:center">No special apps yet. Add one above.</td></tr>';
    return;
  }
  tbody.innerHTML = SPECIAL_APPS.map(a => {
    const icon = a.icon_url
      ? `<img src="${escapeHtml(a.icon_url)}" style="width:28px;height:28px;object-fit:contain;border-radius:6px;vertical-align:middle" onerror="this.style.display='none'">`
      : `<span style="font-size:1.4rem">${escapeHtml(a.icon_emoji||'⭐')}</span>`;
    return `<tr>
      <td><div style="display:flex;align-items:center;gap:8px">${icon}<strong>${escapeHtml(a.name)}</strong></div></td>
      <td style="color:var(--green);font-weight:600" id="sa-val-${a.id}">$${Number(a.value).toFixed(2)}</td>
      <td>
        <div style="display:flex;gap:4px">
          <button class="btn-sm" onclick="openEditSpecialApp(${a.id})">✏️ Edit</button>
          <button class="btn-sm btn-sm-danger" onclick="deleteSpecialApp(${a.id})">Delete</button>
        </div>
      </td>
    </tr>`;
  }).join('');
}

window.openEditSpecialApp = function(id) {
  const app = SPECIAL_APPS.find(a => a.id == id);
  if (!app) return;
  document.getElementById('edit-sa-id').value = id;
  document.getElementById('edit-sa-name').value = app.name;
  document.getElementById('edit-sa-value').value = Number(app.value).toFixed(2);
  document.getElementById('edit-special-app-modal').style.display = 'flex';
};

window.closeEditSpecialAppModal = function() {
  document.getElementById('edit-special-app-modal').style.display = 'none';
};

window.saveEditSpecialApp = async function() {
  const id    = parseInt(document.getElementById('edit-sa-id')?.value || '0');
  const value = parseFloat(document.getElementById('edit-sa-value')?.value || '0');
  if (!id)             return showToast('Invalid app', 'error');
  if (!value || value <= 0) return showToast('Enter a valid value greater than 0', 'error');
  try {
    await apiCall('admin_update_special_app', { id, value });
    // Update in-memory and UI without full reload
    const app = SPECIAL_APPS.find(a => a.id == id);
    if (app) app.value = value;
    const cell = document.getElementById(`sa-val-${id}`);
    if (cell) cell.textContent = '$' + value.toFixed(2);
    closeEditSpecialAppModal();
    showToast('Value updated!', 'success');
  } catch(e) { showToast(e.message || 'Failed to update', 'error'); }
};

function openAddSpecialAppModal() {
  document.getElementById('add-special-app-modal').style.display = 'flex';
}
function closeAddSpecialAppModal() {
  document.getElementById('add-special-app-modal').style.display = 'none';
  ['sa-name','sa-icon','sa-icon-url','sa-value'].forEach(id => { const el = document.getElementById(id); if(el) el.value=''; });
}

window.addSpecialApp = async function() {
  const name    = document.getElementById('sa-name')?.value.trim();
  const icon    = document.getElementById('sa-icon')?.value.trim() || '⭐';
  const iconUrl = document.getElementById('sa-icon-url')?.value.trim() || '';
  const value   = parseFloat(document.getElementById('sa-value')?.value || '0');
  if (!name) return showToast('App name is required', 'error');
  if (!value || value <= 0) return showToast('Enter a valid value', 'error');
  try {
    await apiCall('admin_add_special_app', { name, icon_emoji: icon, icon_url: iconUrl, value });
    closeAddSpecialAppModal();
    await loadSpecialApps();
    showToast('Special app added!', 'success');
  } catch(e) { showToast(e.message||'Failed', 'error'); }
};

window.deleteSpecialApp = async function(id) {
  if (!confirm('Delete this special app? Any consecutive orders using it will also be removed.')) return;
  try {
    await apiCall('admin_delete_special_app', { id });
    await loadSpecialApps();
    showToast('Special app deleted', 'success');
  } catch(e) { showToast(e.message||'Failed', 'error'); }
};

// =============================================
// CONSECUTIVE ORDER
// =============================================
let coUserId = null;

window.openConsecutiveOrderModal = async function(userId, userName) {
  coUserId = userId;
  document.getElementById('co-user-label').textContent = `User: ${userName} (ID: ${userId})`;
  if (!SPECIAL_APPS.length) {
    try { const r = await apiCall('admin_get_special_apps'); SPECIAL_APPS = r.apps || []; } catch(e) {}
  }
  // Reset range filters and populate dropdowns with all apps
  const minEl = document.getElementById('co-val-min');
  const maxEl = document.getElementById('co-val-max');
  if (minEl) minEl.value = '';
  if (maxEl) maxEl.value = '';
  filterSpecialAppsByRange();
  document.getElementById('co-position').value = 1;
  document.getElementById('co-set').value = '1';
  document.getElementById('consecutive-order-modal').style.display = 'flex';
};

window.filterSpecialAppsByRange = function() {
  const min = parseFloat(document.getElementById('co-val-min')?.value || '0') || 0;
  const max = parseFloat(document.getElementById('co-val-max')?.value || '0') || Infinity;
  const filtered = SPECIAL_APPS.filter(a => {
    const v = Number(a.value);
    return v >= min && (max === Infinity || v <= max);
  });
  const makeOptions = (excludeVal) => {
    const opts = '<option value="">— None —</option>' +
      filtered.map(a => `<option value="${a.id}" data-value="${a.value}">${escapeHtml(a.name)} — $${Number(a.value).toFixed(2)}</option>`).join('');
    return opts;
  };
  const sel1 = document.getElementById('co-special-app');
  const sel2 = document.getElementById('co-special-app2');
  if (sel1) sel1.innerHTML = makeOptions(null);
  if (sel2) sel2.innerHTML = '<option value="">— None (optional) —</option>' +
    filtered.map(a => `<option value="${a.id}">${escapeHtml(a.name)} — $${Number(a.value).toFixed(2)}</option>`).join('');
  updateCoValueDisplay();
};

window.updateCoValueDisplay = function() {
  const sel1 = document.getElementById('co-special-app');
  const sel2 = document.getElementById('co-special-app2');
  const v1El = document.getElementById('co-val-display1');
  const v2El = document.getElementById('co-val-display2');
  if (sel1 && v1El) {
    const opt = sel1.options[sel1.selectedIndex];
    const val = opt?.dataset?.value;
    v1El.textContent = val ? `Value: $${Number(val).toFixed(2)} (deducted from balance)` : '';
  }
  if (sel2 && v2El) {
    const opt2 = sel2.options[sel2.selectedIndex];
    const val2 = opt2?.dataset?.value;
    v2El.textContent = val2 ? `Value: $${Number(val2).toFixed(2)} (displayed only — no balance deduction)` : '';
  }
};

function closeConsecutiveOrderModal() {
  document.getElementById('consecutive-order-modal').style.display = 'none';
  coUserId = null;
}

window.saveConsecutiveOrder = async function() {
  if (!coUserId) return;
  const specialAppId  = parseInt(document.getElementById('co-special-app')?.value  || '0');
  const specialAppId2 = parseInt(document.getElementById('co-special-app2')?.value || '0');
  const position      = parseInt(document.getElementById('co-position')?.value || '0');
  const setNumber     = parseInt(document.getElementById('co-set')?.value || '1');
  if (!specialAppId) return showToast('Please select a special app', 'error');
  if (!position || position < 1) return showToast('Position must be at least 1', 'error');
  try {
    await apiCall('admin_set_consecutive_order', {
      user_id: coUserId, special_app_id: specialAppId,
      special_app_id2: specialAppId2 || 0,
      position, set_number: setNumber
    });
    closeConsecutiveOrderModal();
    showToast('Consecutive order set!', 'success');
  } catch(e) { showToast(e.message || 'Failed', 'error'); }
};

window.clearConsecutiveOrder = async function() {
  if (!coUserId) return;
  if (!confirm("Clear this user's consecutive order?")) return;
  try {
    await apiCall('admin_clear_consecutive_order', { user_id: coUserId });
    closeConsecutiveOrderModal();
    showToast('Consecutive order cleared', 'success');
  } catch(e) { showToast(e.message||'Failed', 'error'); }
};

// =============================================
// SEED EXTRA APPS
// =============================================
let _extraSeeded = false;
async function seedExtraAppsIfNeeded() {
  if (_extraSeeded) return;
  try {
    await apiCall('admin_seed_extra_apps');
    _extraSeeded = true;
  } catch(e) { /* not admin or already seeded */ }
}

// =============================================
// INITIALIZE ADMIN PAGE
// =============================================

// =============================================
// COLLAPSIBLE SIDEBAR
// =============================================
function toggleAdminSidebar() {
  const sidebar = document.getElementById('admin-sidebar');
  const main    = document.querySelector('.dash-main');
  const btn     = document.getElementById('sidebar-toggle-btn');
  if (!sidebar) return;
  const collapsed = sidebar.classList.toggle('collapsed');
  if (main)  main.classList.toggle('sidebar-collapsed', collapsed);
  if (btn)   btn.title = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
  localStorage.setItem('admin_sidebar_collapsed', collapsed ? '1' : '0');
}

document.addEventListener('DOMContentLoaded', async function() {
  console.log('Admin page loaded');
  setAdminDate();
  // Restore sidebar collapsed state
  if (localStorage.getItem('admin_sidebar_collapsed') === '1') {
    const sidebar = document.getElementById('admin-sidebar');
    const main    = document.querySelector('.dash-main');
    if (sidebar) sidebar.classList.add('collapsed');
    if (main)    main.classList.add('sidebar-collapsed');
    const btn = document.getElementById('sidebar-toggle-btn');
    if (btn) btn.title = 'Expand sidebar';
  }
  await checkAdminAuth();
  
  // Add enter key support for login
  const passwordInput = document.getElementById('admin-password');
  const usernameInput = document.getElementById('admin-username');
  
  if (passwordInput) {
    passwordInput.addEventListener('keypress', function(e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        adminLogin();
      }
    });
  }
  
  if (usernameInput) {
    usernameInput.addEventListener('keypress', function(e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        adminLogin();
      }
    });
  }
  
  // Close modals when clicking outside
  const resetModal = document.getElementById('reset-pass-modal');
  if (resetModal) {
    resetModal.addEventListener('click', function(e) {
      if (e.target === this) closeResetPassModal();
    });
  }
  
  const addAdModal = document.getElementById('add-ad-modal');
  if (addAdModal) {
    addAdModal.addEventListener('click', function(e) {
      if (e.target === this) closeAddAdModal();
    });
  }
  
  const addUserModal = document.getElementById('add-user-modal');
  if (addUserModal) {
    addUserModal.addEventListener('click', function(e) {
      if (e.target === this) closeAddUserModal();
    });
  }
  
  // Make adminLogin globally accessible
  window.adminLogin = adminLogin;
  window.logout = logout;
});
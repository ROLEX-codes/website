// =============================================
// MOBURST - MAIN APPLICATION
// Complete working version with auto-refresh after upload
// =============================================

let currentUser = null;
let uploadTimer = null;
let currentUploadAd = null;
let allTransactions = [];
let watchedAds = new Set();
let currentActiveAd = null;
let isAutoUploading = false;
let autoUploadQueue = [];
let currentSet = 1;
let appSettings = {};

const DASH_TAB_IDS = ['overview', 'ads', 'wallet', 'history', 'referrals'];
let currentDashTab = 'overview';

// =============================================
// BACKEND API (MySQL via PHP)
// =============================================
const API_ENDPOINT = './api.php';

async function apiCall(action, data = {}) {
  try {
    const res = await fetch(`${API_ENDPOINT}?action=${encodeURIComponent(action)}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(data),
    });
    const json = await res.json();
    if (!json || json.ok !== true) {
      throw new Error(json?.error || 'Request failed');
    }
    return json;
  } catch (e) {
    console.error(`API call failed for ${action}:`, e);
    throw e;
  }
}

// =============================================
// APP SETTINGS + CUSTOMER SERVICE
// =============================================
async function fetchAppSettings() {
  try {
    const resp = await apiCall('get_settings');
    appSettings = resp.settings || {};
  } catch (e) { appSettings = {}; }
}

window.openCustomerService = function() {
  const username = (appSettings.telegram_username || '').trim();
  if (!username) { showToast('Customer service not configured yet.', 'info'); return; }
  window.open('https://t.me/' + encodeURIComponent(username), '_blank', 'noopener,noreferrer');
};

// =============================================
// LOCAL TIME HELPERS
// =============================================
/** Format a UTC ISO date string into the user's local time */
function formatLocalTime(utcStr) {
  if (!utcStr) return '';
  try {
    const d = new Date(utcStr.replace(' ', 'T') + 'Z');
    return d.toLocaleString(undefined, {
      year: 'numeric', month: '2-digit', day: '2-digit',
      hour: '2-digit', minute: '2-digit', hour12: false
    });
  } catch(e) { return utcStr; }
}

// =============================================
// MIDNIGHT DAILY PROFIT RESET
// =============================================
function scheduleMidnightReset() {
  const now = new Date();
  const tomorrow = new Date(now);
  tomorrow.setDate(tomorrow.getDate() + 1);
  tomorrow.setHours(0, 0, 0, 500); // 0:00:00.5 next day local time
  const msUntilMidnight = tomorrow - now;
  setTimeout(async () => {
    if (currentUser) {
      try {
        // Tell server to reset daily_profit + today_uploads
        await apiCall('reset_daily_profit');
      } catch(e) {}
      // Reset all daily counters on the client immediately
      currentUser.dailyProfit  = 0;
      currentUser.todayUploads = 0;
      // Re-sync from server to get fresh state
      try { await syncDashboard(); } catch(e) { updateStats(); }
      showToast('New day started! Daily stats have been reset.', 'info');
    }
    scheduleMidnightReset(); // reschedule for next midnight
  }, msUntilMidnight);
}

// =============================================
// FETCH NEXT APP AFTER UPLOAD - NO PAGE REFRESH
// =============================================
async function fetchNextAppAfterUpload(setNum) {
    try {
        console.log('Fetching next app for set:', setNum);
        const resp = await apiCall('get_dashboard', { set: setNum });
        
        if (resp.currentAd) {
            currentActiveAd = resp.currentAd;
            console.log('Next app loaded:', currentActiveAd.name);
        } else {
            currentActiveAd = null;
            console.log('No next app available');
        }
        
        if (resp.user) {
            currentUser = resp.user;
            currentUser.setUploads = resp.setUploads;
            currentUser.otherSetUploads = resp.otherSetUploads || 0;
            currentUser.maxUploadsPerSet = resp.maxUploadsPerSet;
            currentUser.remainingUploads = resp.remainingUploads;
            currentUser.currentSet = resp.currentSet;
            currentUser.canUpload = resp.canUpload;
        }
        
        currentSet = resp.currentSet;
        
        if (resp.ads) {
            watchedAds.clear();
            resp.ads.forEach(a => {
                if (a.watchedToday) watchedAds.add(a.id);
            });
        }
        
        if (resp.transactions) {
            allTransactions = resp.transactions.slice().reverse();
        }
        
        updateStats();
        renderActiveApp();
        renderHistory();
        renderUserTransactions();
        renderActivity();
        
        return true;
    } catch (e) {
        console.error('Failed to fetch next app:', e);
        return false;
    }
}

// =============================================
// PAGE NAVIGATION
// =============================================
window.showPage = function(page) {
  console.log('Showing page:', page);
  
  const pages = ['landing', 'login', 'register', 'dashboard'];
  pages.forEach(p => {
    const element = document.getElementById('page-' + p);
    if (element) {
      element.style.display = 'none';
      element.classList.remove('active');
    }
  });
  
  const target = document.getElementById('page-' + page);
  if (target) {
    target.style.display = page === 'dashboard' ? 'flex' : 'block';
    target.classList.add('active');
  }
  
  window.scrollTo(0, 0);
  
  if (page !== 'dashboard') {
    localStorage.removeItem('moburst_user');
  }
  localStorage.setItem('moburst_page', page);
};

// =============================================
// PAGE STATE PERSISTENCE
// =============================================
function savePageState() {
  if (currentUser) {
    localStorage.setItem('moburst_user', JSON.stringify({
      id: currentUser.id,
      name: currentUser.name,
      email: currentUser.email,
      role: currentUser.role
    }));
    localStorage.setItem('moburst_page', 'dashboard');
    localStorage.setItem('moburst_currentSet', String(currentSet));
    localStorage.setItem('moburst_dash_tab', currentDashTab);
  } else {
    const activePage = document.querySelector('.page.active')?.id;
    if (activePage) {
      const pageName = activePage.replace('page-', '');
      if (pageName !== 'dashboard') {
        localStorage.setItem('moburst_page', pageName);
      }
      localStorage.removeItem('moburst_user');
    }
  }
}

async function restorePageState() {
  const savedUser = localStorage.getItem('moburst_user');
  const savedSet = localStorage.getItem('moburst_currentSet');
  const savedTab = localStorage.getItem('moburst_dash_tab');
  
  if (savedUser) {
    try {
      const userData = JSON.parse(savedUser);
      const resp = await apiCall('get_profile');
      if (resp.ok && resp.user) {
        currentUser = resp.user;
        if (userData.role === 'admin') {
          window.location.href = './admin.html';
          return true;
        }
        if (savedSet) currentSet = parseInt(savedSet, 10) || 1;
        currentDashTab = savedTab && DASH_TAB_IDS.includes(savedTab) ? savedTab : 'overview';
        await syncDashboard();
        loadDashboard();
        window.showPage('dashboard');
        window.showDashTab(currentDashTab);
        return true;
      }
    } catch (e) {
      localStorage.removeItem('moburst_user');
      localStorage.removeItem('moburst_page');
      localStorage.removeItem('moburst_dash_tab');
    }
  }
  
  window.showPage('landing');
  return false;
}

// =============================================
// NOTIFICATIONS
// =============================================
let NOTIFICATIONS = [];

async function syncNotifications() {
  try {
    const resp = await apiCall('get_notifications');
    NOTIFICATIONS = resp.notifications || [];
  } catch (e) {
    console.warn('syncNotifications failed:', e);
    NOTIFICATIONS = [];
  }
  updateNotifBadge();
}

function updateNotifBadge() {
  const count = NOTIFICATIONS.filter(n => n.unread).length;
  const badge = document.getElementById('notif-badge');
  const badgeTop = document.getElementById('notif-badge-top');
  if (badge) { badge.textContent = count; badge.style.display = count > 0 ? '' : 'none'; }
  if (badgeTop) { badgeTop.textContent = count; badgeTop.style.display = count > 0 ? '' : 'none'; }
}

// =============================================
// DASHBOARD SYNC
// =============================================
async function syncDashboard() {
  try {
    const resp = await apiCall('get_dashboard', { set: currentSet });

    currentUser = resp.user;
    currentActiveAd = resp.currentAd;
    // Attach pending balance from API response
    currentUser.pendingBalance = resp.pendingBalance || 0;
    
    if (resp.setUploads !== undefined) {
      currentUser.setUploads = resp.setUploads;
      currentUser.otherSetUploads = resp.otherSetUploads || 0;
      currentUser.maxUploadsPerSet = resp.maxUploadsPerSet;
      currentUser.remainingUploads = resp.remainingUploads;
      currentUser.currentSet = resp.currentSet;
      currentUser.canUpload = resp.canUpload;
    }
    
    currentSet = resp.currentSet;

    watchedAds.clear();
    (resp.ads || []).forEach(a => {
      if (a.watchedToday) watchedAds.add(a.id);
    });

    allTransactions = (resp.transactions || []).slice().reverse();

    await syncNotifications();
    renderActiveApp();
    renderHistory();
    renderUserTransactions();
    renderActivity();
    
    if (isAutoUploading && autoUploadQueue.length > 0) {
      processAutoUploadQueue();
    }
  } catch (e) {
    console.error('Sync dashboard failed:', e);
    showToast('Failed to load dashboard data', 'error');
  }
}

// =============================================
// MANUAL REFRESH FUNCTION
// =============================================
window.manualRefresh = async function() {
  showToast('Refreshing dashboard...', 'info');
  await syncDashboard();
  loadDashboard();
  showToast('Dashboard refreshed!', 'success');
};

// =============================================
// AUTH FUNCTIONS
// =============================================
window.registerUser = async function() {
  console.log('Register function called');
  const username = document.getElementById('reg-username').value.trim();
  const phone = document.getElementById('reg-phone').value.trim();
  const email = document.getElementById('reg-email')?.value.trim() || '';
  const password = document.getElementById('reg-password').value;
  const confirmPass = document.getElementById('reg-confirm-password').value;
  const withdrawPass = document.getElementById('reg-withdraw-password').value;
  const confirmWithdrawPass = document.getElementById('reg-confirm-withdraw-password').value;

  if (!username || !phone || !password) {
    showToast('Please fill in all required fields', 'error');
    return;
  }
  
  if (password.length < 4) {
    showToast('Password must be at least 4 characters', 'error');
    return;
  }
  
  if (password !== confirmPass) {
    showToast('Passwords do not match', 'error');
    return;
  }
  
  if (withdrawPass.length < 4) {
    showToast('Withdraw password must be at least 4 characters', 'error');
    return;
  }
  
  if (withdrawPass !== confirmWithdrawPass) {
    showToast('Withdraw passwords do not match', 'error');
    return;
  }
  
  if (!email) {
    showToast('Email is required', 'error');
    return;
  }
  
  const emailRegex = /^[^\s@]+@([^\s@]+\.)+[^\s@]+$/;
  if (!emailRegex.test(email)) {
    showToast('Please enter a valid email address', 'error');
    return;
  }

  try {
    showToast('Creating account...', 'info');
    
    const invitationCode = (document.getElementById('reg-invitation-code')?.value || '').trim().toUpperCase();
    const resp = await apiCall('register', { 
      username, 
      email, 
      phone, 
      password, 
      confirm_password: confirmPass, 
      withdraw_password: withdrawPass, 
      confirm_withdraw_password: confirmWithdrawPass,
      invitation_code: invitationCode
    });
    
    if (resp.ok && resp.user) {
      currentUser = resp.user;
      showToast(`Welcome to Moburst, ${username}! 🎉`, 'success');
      const t = localStorage.getItem('moburst_dash_tab');
      currentDashTab = t && DASH_TAB_IDS.includes(t) ? t : 'overview';
      await syncDashboard();
      loadDashboard();
      window.showPage('dashboard');
      window.showDashTab(currentDashTab);
      savePageState();
    } else {
      showToast(resp.error || 'Registration failed', 'error');
    }
  } catch (e) {
    console.error('Registration error:', e);
    showToast(e.message || 'Registration failed. Please try again.', 'error');
  }
};

window.loginUser = async function() {
  console.log('Login function called');
  const usernameOrEmail = document.getElementById('login-username').value.trim();
  const pass = document.getElementById('login-pass').value;

  if (!usernameOrEmail || !pass) {
    showToast('Please enter username/email and password', 'error');
    return;
  }

  try {
    showToast('Logging in...', 'info');
    
    const resp = await apiCall('login', { username: usernameOrEmail, password: pass });
    const user = resp.user;
    
    if (!user) {
      showToast('Invalid response from server', 'error');
      return;
    }
    
    if (user.status === 'suspended') {
      showToast('Account suspended. Contact support.', 'error');
      return;
    }

    showToast(`Welcome back, ${user.name || 'user'}! 👋`, 'success');

    if (user.role === 'admin') {
      window.location.href = './admin.html';
    } else {
      currentUser = user;
      const t = localStorage.getItem('moburst_dash_tab');
      currentDashTab = t && DASH_TAB_IDS.includes(t) ? t : 'overview';
      await syncDashboard();
      loadDashboard();
      window.showPage('dashboard');
      window.showDashTab(currentDashTab);
      savePageState();
    }
  } catch (e) {
    console.error('Login error:', e);
    showToast(e.message || 'Invalid username/email or password', 'error');
  }
};

window.demoLogin = async function(type) {
  console.log('Demo login called:', type);
  try {
    if (type === 'user') {
      const resp = await apiCall('demo_login', { type: 'user' });
      if (resp.ok && resp.user) {
        currentUser = resp.user;
        showToast(`Logged in as ${currentUser.name} (Demo User)`, 'info');
        const t = localStorage.getItem('moburst_dash_tab');
        currentDashTab = t && DASH_TAB_IDS.includes(t) ? t : 'overview';
        await syncDashboard();
        loadDashboard();
        window.showPage('dashboard');
        window.showDashTab(currentDashTab);
        savePageState();
      } else {
        showToast('Demo login failed', 'error');
      }
    } else {
      const resp = await apiCall('demo_login', { type: 'admin' });
      if (resp.ok && resp.user) {
        showToast('Logged in as Admin', 'info');
        window.location.href = './admin.html';
      } else {
        showToast('Admin demo login failed', 'error');
      }
    }
  } catch (e) {
    console.error('Demo login error:', e);
    showToast(e.message || 'Demo login failed', 'error');
  }
};

async function logout() {
  try {
    await apiCall('logout');
  } catch (e) {}
  currentUser = null;
  currentActiveAd = null;
  currentDashTab = 'overview';
  watchedAds.clear();
  NOTIFICATIONS = [];
  isAutoUploading = false;
  autoUploadQueue = [];
  localStorage.removeItem('moburst_dash_tab');
  window.showPage('landing');
  showToast('Logged out successfully', 'info');
  savePageState();
}

window.logoutWithConfirm = function() {
  if (confirm('Are you sure you want to logout?')) {
    logout();
  }
};

// =============================================
// MOBILE SIDEBAR FUNCTIONS
// =============================================
window.toggleMobileSidebar = function() {
  const sidebar = document.getElementById('mobile-sidebar');
  const overlay = document.getElementById('mobile-overlay');
  const hamburger = document.getElementById('hamburger-dash');
  
  if (sidebar) {
    sidebar.classList.toggle('open');
    if (overlay) overlay.classList.toggle('open');
    document.body.style.overflow = sidebar.classList.contains('open') ? 'hidden' : '';
    
    if (hamburger) {
      hamburger.classList.toggle('open');
    }
  }
};

window.closeMobileSidebar = function() {
  const sidebar = document.getElementById('mobile-sidebar');
  const overlay = document.getElementById('mobile-overlay');
  const hamburger = document.getElementById('hamburger-dash');
  
  if (sidebar && sidebar.classList.contains('open')) {
    sidebar.classList.remove('open');
    if (overlay) overlay.classList.remove('open');
    document.body.style.overflow = '';
    if (hamburger) hamburger.classList.remove('open');
  }
};

window.selectMobileTab = function(tabName) {
  showDashTab(tabName);
  window.closeMobileSidebar();
  
  document.querySelectorAll('.mobile-sidebar-item').forEach(item => {
    item.classList.remove('active');
    if (item.getAttribute('data-tab') === tabName) {
      item.classList.add('active');
    }
  });
};

// =============================================
// AVATAR DROPDOWN MENU FUNCTIONS
// =============================================
window.toggleAvatarDropdown = function() {
  const dropdown = document.getElementById('avatar-dropdown-menu');
  if (dropdown) {
    dropdown.classList.toggle('show');
  }
};

function closeAvatarDropdown() {
  const dropdown = document.getElementById('avatar-dropdown-menu');
  if (dropdown) {
    dropdown.classList.remove('show');
  }
}

// =============================================
// SET SWITCHING
// =============================================
window.switchSet = async function(setNumber) {
  if (setNumber === currentSet) {
    showToast(`Already on Set ${setNumber}`, 'info');
    return;
  }
  
  currentSet = setNumber;
  showToast(`Switched to Set ${setNumber}`, 'success');
  await syncDashboard();
  loadDashboard();
  savePageState();
};

// =============================================
// USER DASHBOARD
// =============================================
function loadDashboard() {
  if (!currentUser) return;
  const u = currentUser;
  document.getElementById('dash-greet').textContent = u.name.split(' ')[0];
  document.getElementById('dash-username').textContent = u.name;
  document.getElementById('dash-tier').textContent = getTierBadge(u.tier);
  
  const initials = u.name.split(' ').map(n => n[0]).join('').slice(0, 2).toUpperCase();
  document.getElementById('dash-avatar').textContent = initials;
  const topAvatar = document.getElementById('dash-avatar-top');
  if (topAvatar) topAvatar.textContent = initials;
  
  const mobileAvatar = document.getElementById('mobile-user-avatar');
  const mobileUserName = document.getElementById('mobile-user-name');
  const mobileUserTier = document.getElementById('mobile-user-tier');
  if (mobileAvatar) mobileAvatar.textContent = initials;
  if (mobileUserName) mobileUserName.textContent = u.name;
  if (mobileUserTier) mobileUserTier.textContent = getTierBadge(u.tier);
  
  const dropdownUsername = document.getElementById('dropdown-username');
  const dropdownTier = document.getElementById('dropdown-tier');
  if (dropdownUsername) dropdownUsername.textContent = u.name;
  if (dropdownTier) dropdownTier.textContent = getTierBadge(u.tier);
  
  document.getElementById('dash-date').textContent = new Date().toLocaleDateString(undefined, { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
  document.getElementById('ref-code').textContent = u.invitation_code || u.id;
  updateStats();
  renderTodayAds();
  renderActivity();
  renderUserTransactions();
  renderHistory();
  renderActiveApp();
  savePageState();
}

function updateStats() {
  const u = currentUser;
  document.getElementById('stat-balance').textContent = '$' + u.balance.toFixed(2);
  document.getElementById('stat-ads').textContent = u.todayUploads || 0;
  document.getElementById('stat-earned').textContent = '$' + (u.dailyProfit || 0).toFixed(2);
  document.getElementById('stat-refs').textContent = u.referrals;
  document.getElementById('wallet-balance').textContent = '$' + u.balance.toFixed(2);
  document.getElementById('wallet-user').textContent = u.name;
  document.getElementById('ref-count').textContent = u.referrals;
  document.getElementById('ref-earned').textContent = '$' + (u.referrals * 2.5).toFixed(2);
  // Credit score display — sidebar widget (desktop + mobile)
  const score = typeof u.creditScore === 'number' ? u.creditScore : 100;
  const pct = Math.min(100, Math.max(0, score));
  let csColor, csLabel, csDesc;
  if (pct >= 90)      { csColor='#10b981'; csLabel='Excellent'; csDesc='Account in excellent standing.'; }
  else if (pct >= 75) { csColor='#3b82f6'; csLabel='Good';      csDesc='Account in good standing.'; }
  else if (pct >= 55) { csColor='#f59e0b'; csLabel='Fair';      csDesc='Credit score could be improved.'; }
  else if (pct >= 35) { csColor='#f97316'; csLabel='Poor';      csDesc='Account needs attention.'; }
  else                { csColor='#ef4444'; csLabel='Critical';  csDesc='Please contact support.'; }

  // Desktop sidebar elements
  const scoreVal   = document.getElementById('credit-score-val');
  const scoreDonut = document.getElementById('credit-score-donut');
  const scoreBadge = document.getElementById('credit-score-badge');
  const scoreBar   = document.getElementById('credit-score-bar');
  const scoreDesc  = document.getElementById('credit-score-desc');
  const scoreRing  = document.getElementById('credit-score-ring');

  if (scoreVal)   scoreVal.textContent  = pct;
  if (scoreDonut) scoreDonut.textContent = pct;
  if (scoreBar)   { scoreBar.style.width = pct + '%'; scoreBar.style.background = csColor; }
  if (scoreBadge) { scoreBadge.textContent = csLabel; scoreBadge.style.color = csColor; }
  if (scoreDesc)  scoreDesc.textContent  = csDesc;
  if (scoreRing)  {
    // SVG circle: r=18, circumference = 2π×18 ≈ 113.1
    const circumference = 113.1;
    scoreRing.style.strokeDashoffset = circumference * (1 - pct / 100);
    scoreRing.setAttribute('stroke', csColor);
  }

  // Mobile sidebar elements
  const mScoreVal   = document.getElementById('credit-score-val-mobile');
  const mScoreBar   = document.getElementById('credit-score-bar-mobile');
  const mScoreBadge = document.getElementById('credit-score-badge-mobile');
  if (mScoreVal)   mScoreVal.textContent  = pct;
  if (mScoreBar)   { mScoreBar.style.width = pct + '%'; mScoreBar.style.background = csColor; }
  if (mScoreBadge) { mScoreBadge.textContent = csLabel; mScoreBadge.style.color = csColor; }

  // Pending balance display — always show card, update amount immediately
  const pendingEl = document.getElementById('stat-pending');
  if (pendingEl) {
    const pending = parseFloat(u.pendingBalance) || 0;
    pendingEl.textContent = '$' + pending.toFixed(2);
    const card = document.getElementById('pending-balance-card');
    // Show the card as soon as there is any pending amount; hide only when zero
    if (card) card.style.display = pending > 0 ? '' : 'none';
  }
}

function getTierBadge(tier) {
  const t = { 'Starter': '🥉 Starter', 'Regular': '🥈 Regular','Pro Earner': '🥇 Pro Earner', 'Premium': '💎 Premium', 'Admin': '🔑 Admin' };
  return t[tier] || tier;
}

/** Matches api.php commission_rate_for_tier (display percent, e.g. 1, 1.5, 2) */
function commissionPercentForTier(tier) {
  const t = (tier || 'Starter').trim();
  const map = { Starter: 1, Regular: 1.5, 'Pro Earner': 2, Premium: 2 };
  return map[t] ?? 1;
}

/** Special app commission rates: Starter 3%, Regular 4%, Pro 5%, Premium 6% */
function specialCommissionPercentForTier(tier) {
  const t = (tier || 'Starter').trim();
  const map = { Starter: 3, Regular: 4, 'Pro Earner': 5, Premium: 6 };
  return map[t] ?? 3;
}

function formatCommissionPercentDisplay(rate) {
  const n = Number(rate);
  if (Number.isNaN(n)) return '1';
  if (Math.abs(n - Math.round(n)) < 0.001) return String(Math.round(n));
  return (Math.round(n * 10) / 10).toString();
}

function renderActiveApp() {
  const appCard = document.getElementById('active-app-card');
  const noAppMsg = document.getElementById('no-app-message');
  const appIconElement = document.getElementById('active-app-icon');
  
  if (currentUser) {
    const setUploads = currentUser.setUploads || 0;
    const otherSetUploads = currentUser.otherSetUploads || 0;
    const maxUploads = currentUser.maxUploadsPerSet || 40;
    const tier = currentUser.tier || 'Starter';
    const remaining = maxUploads - setUploads;
    const percent = (setUploads / maxUploads) * 100;
    
    const uploadTierEl = document.getElementById('upload-tier');
    const uploadCountEl = document.getElementById('upload-count');
    const uploadRemainingEl = document.getElementById('upload-remaining');
    const uploadProgressEl = document.getElementById('upload-progress');
    
    if (uploadTierEl) uploadTierEl.textContent = tier;
    if (uploadCountEl) uploadCountEl.textContent = `${setUploads}/${maxUploads}`;
    if (uploadRemainingEl) uploadRemainingEl.textContent = remaining;
    if (uploadProgressEl) uploadProgressEl.style.width = `${percent}%`;
  }
  
  if (!currentActiveAd) {
    if (appCard) appCard.style.display = 'none';
    if (noAppMsg) noAppMsg.style.display = 'block';
    return;
  }
  
  if (appCard) appCard.style.display = 'block';
  if (noAppMsg) noAppMsg.style.display = 'none';
  
  if (appIconElement) {
    if (currentActiveAd.icon_url && currentActiveAd.icon_url !== '') {
      appIconElement.innerHTML = `<img src="${currentActiveAd.icon_url}" alt="${currentActiveAd.name}" style="width: 80px; height: 80px; object-fit: contain; border-radius: 16px;">`;
      appIconElement.style.fontSize = 'unset';
    } else if (currentActiveAd.icon) {
      appIconElement.innerHTML = currentActiveAd.icon;
      appIconElement.style.fontSize = '5rem';
    } else {
      appIconElement.innerHTML = '📱';
      appIconElement.style.fontSize = '5rem';
    }
  }
  
  document.getElementById('active-app-name').textContent = currentActiveAd.name;
  document.getElementById('active-app-category').textContent = currentActiveAd.category;
  document.getElementById('active-app-value').textContent = `$${currentActiveAd.value.toFixed(2)}`; // app value shown for info only
  document.getElementById('active-app-commission').textContent = `$${currentActiveAd.commission.toFixed(2)}`;
  document.getElementById('active-app-rebate').textContent = `$${currentActiveAd.rebate.toFixed(2)}`;

  const ratePct =
    currentActiveAd.commissionRate != null && currentActiveAd.commissionRate !== ''
      ? currentActiveAd.commissionRate
      : commissionPercentForTier(currentUser?.tier);
  const rateEl = document.getElementById('active-app-commission-rate');
  if (rateEl) rateEl.textContent = formatCommissionPercentDisplay(ratePct);
}

window.openAdModalFromActiveApp = function() {
  if (!currentActiveAd) {
    showToast('No app available at the moment', 'error');
    return;
  }
  
  if (currentActiveAd.watchedToday) {
    showToast(`Getting next available app...`, 'info');
    fetchNextAppAfterUpload(currentSet);
    return;
  }
  
  if (currentUser.setUploads >= currentUser.maxUploadsPerSet) {
    showToast(`Set ${currentSet} upload limit reached!`, 'error');
    return;
  }
  
  // Always proceed with upload - API handles insufficient balance as pending
  const valueToDeduct = currentActiveAd.value || 0;
  openAdModal(currentActiveAd.id, false, currentSet);
};

function openAdModal(adId, isAuto = false, setNum = null) {
  const setToUse = setNum || currentSet;
  
  const ad = currentActiveAd;
  if (!ad || ad.id !== adId) {
    showToast('App not available. Fetching next app...', 'info');
    fetchNextAppAfterUpload(setToUse);
    return;
  }
  
  const alreadyUploaded = watchedAds.has(ad.id);
  if (alreadyUploaded) { 
    showToast(`Getting next available app...`, 'info');
    fetchNextAppAfterUpload(setToUse);
    return; 
  }
  
  // Check minimum balance requirement ($70)
  if ((currentUser.balance || 0) < 70) {
    showToast('You need a minimum balance of $70.00 to start working. Please make a deposit.', 'error');
    return;
  }
  if (!currentUser.canUpload || currentUser.remainingUploads <= 0) {
    showToast(`Set ${setToUse} upload limit reached!`, 'error');
    return;
  }
  
  const valueToDeduct = ad.value || 0;
  // NOTE: Do NOT block here if balance < value — the API will record it as a pending
  // upload and the history/pending balance will update immediately after.
  currentUploadAd = ad;
  window.currentUploadIsAuto = isAuto;
  window.currentUploadSet = setToUse;
  
  const modalIcon = document.getElementById('modal-icon');
  if (ad.icon_url && ad.icon_url !== '') {
    modalIcon.innerHTML = `<img src="${ad.icon_url}" alt="${ad.name}" style="width: 48px; height: 48px; object-fit: contain; border-radius: 12px;">`;
  } else {
    modalIcon.textContent = ad.icon || '📱';
  }
  
  document.getElementById('modal-app-name').textContent = ad.name;
  document.getElementById('modal-category').textContent = ad.category;
  document.getElementById('modal-reward').textContent = `+$${ad.rebate.toFixed(2)}`;
  document.getElementById('ring-count').textContent = '5';
  document.getElementById('modal-progress').style.width = '0%';
  document.getElementById('modal-status').textContent = 'Uploading...';
  document.getElementById('ad-modal').style.display = 'flex';
  
  startUploadTimer(5);
}

function startUploadTimer(total) {
  let elapsed = 0;
  const circle = document.getElementById('ring-circle');
  const count = document.getElementById('ring-count');
  const progress = document.getElementById('modal-progress');
  const circumference = 283;

  if (uploadTimer) clearInterval(uploadTimer);
  uploadTimer = setInterval(() => {
    elapsed++;
    const remaining = total - elapsed;
    count.textContent = remaining;
    const pct = elapsed / total;
    if (circle) circle.style.strokeDashoffset = circumference * (1 - pct);
    if (progress) progress.style.width = (pct * 100) + '%';
    if (elapsed >= total) {
      clearInterval(uploadTimer);
      completeUpload();
    }
  }, 1000);
}

async function completeUpload() {
  if (!currentUploadAd || !currentUser) {
    closeAdModal();
    return;
  }
  
  const ad = currentUploadAd;
  const isAuto = window.currentUploadIsAuto || false;
  const setNum = window.currentUploadSet || currentSet;

  document.getElementById('modal-status').textContent = `Processing...`;

  try {
    console.log('Completing upload for ad:', ad.id, 'set:', setNum);
    const resp = await apiCall('watch_ad_complete', { adId: ad.id, set: setNum });
    
    closeAdModal();
    
    if (resp.user) {
      currentUser = resp.user;
      currentUser.setUploads = resp.setUploads;
      currentUser.otherSetUploads = resp.otherSetUploads;
      currentUser.maxUploadsPerSet = resp.maxUploadsPerSet;
      currentUser.remainingUploads = resp.remainingUploads;
      currentUser.currentSet = resp.currentSet;
      currentUser.canUpload = resp.canUpload;
    }
    
    updateStats();
    
    // Check if this was a pending/insufficient balance response  
    if (resp.pending === true) {
      const needed = resp.needed ? `$${Number(resp.needed).toFixed(2)}` : '';
      showToast(`⏳ Upload recorded as Pending${needed ? ' — needs ' + needed : ''}. Check History tab.`, 'warning');
      // Immediately refresh ALL data so the pending entry appears in History
      // and the pending balance shows on the dashboard without any extra click.
      await syncDashboard();
      updateStats();
      renderHistory();
      renderActiveApp();
    } else if (resp.success === true || (resp.earned !== undefined && resp.earned !== null)) {
      // Successful upload
      const earnedCommission = resp.earned ?? resp.commission ?? 0;
      showToast(`✅ Upload successful! +$${earnedCommission.toFixed(2)} earned!`, 'success');
      
      // Immediately fetch and show the next app
      if (resp.remainingUploads > 0) {
        await fetchNextAppAfterUpload(setNum);
        showToast(`📱 Next app ready! Click "Upload & Earn" to continue.`, 'success');
      } else if (resp.remainingUploads === 0) {
        showToast(`🎉 Set ${setNum} complete! Switch to Set ${setNum == 1 ? 2 : 1} to continue.`, 'info');
        await fetchNextAppAfterUpload(setNum);
      } else {
        await fetchNextAppAfterUpload(setNum);
      }
    } else {
      // Fallback - still try to refresh
      showToast(`✅ Upload recorded!`, 'success');
      await fetchNextAppAfterUpload(setNum);
    }
    
    // Handle auto-upload continuation
    if (isAuto && isAutoUploading) {
      setTimeout(() => {
        if (currentUser && currentUser.remainingUploads > 0 && currentActiveAd) {
          processAutoUploadQueue();
        } else if (isAutoUploading) {
          isAutoUploading = false;
          showToast(`Auto-upload paused.`, 'info');
        }
      }, 2000);
    }
    
  } catch (e) {
    closeAdModal();
    const errorMsg = e.message || 'Upload failed';
    console.error('Upload error details:', e);
    
    // Check for specific error types
    if (errorMsg.toLowerCase().includes('insufficient balance')) {
      showToast('⚠️ ' + errorMsg, 'error');
    } else if (errorMsg.toLowerCase().includes('limit reached')) {
      showToast('⚠️ ' + errorMsg, 'error');
    } else {
      showToast('Upload failed: ' + errorMsg, 'error');
    }
    
    // Still try to refresh the app to show current state
    try {
      await fetchNextAppAfterUpload(setNum);
    } catch (refreshError) {
      console.error('Failed to refresh after error:', refreshError);
    }
  }
}

function closeAdModal() {
  if (uploadTimer) { 
    clearInterval(uploadTimer); 
    uploadTimer = null; 
  }
  document.getElementById('ad-modal').style.display = 'none';
}

// =============================================
// RENDER FUNCTIONS
// =============================================
function renderTodayAds() {
  const container = document.getElementById('today-ads-list');
  if (container) {
    // Clear any existing content
    container.innerHTML = '';
    // Create iframe with sandbox to prevent interference
    const iframe = document.createElement('iframe');
    iframe.src = 'bubble-animation.html';
    iframe.style.width = '100%';
    iframe.style.height = '300px';
    iframe.style.border = 'none';
    iframe.style.borderRadius = '12px';
    iframe.style.background = 'transparent';
    iframe.style.pointerEvents = 'none'; // Make iframe non-interactive
    iframe.setAttribute('sandbox', 'allow-same-origin allow-scripts'); // Restrict but allow animation
    container.appendChild(iframe);
  }
}

function renderActivity() {
  const list = document.getElementById('activity-list');
  if (!list) return;
  const userTxns = allTransactions
    .filter(t => t.userId === currentUser.id && t.method !== 'Admin Credit')
    .slice(-5).reverse();
  if (!userTxns.length) {
    list.innerHTML = '<p style="color:var(--text3);font-size:0.85rem">No activity yet. Start uploading!</p>';
    return;
  }
  list.innerHTML = userTxns.map(t => `
    <div class="activity-item">
      <div class="act-icon">${t.type === 'earning' ? '📤' : t.type === 'deposit' ? '💵' : '💸'}</div>
      <div class="act-info">
        <div class="act-title">${t.desc || t.type}</div>
        <div class="act-time">${formatLocalTime(t.date)}</div>
      </div>
      <div class="act-amount" style="color:${t.type === 'withdrawal' ? 'var(--red)' : 'var(--green)'}">
        ${t.type === 'withdrawal' ? '-' : '+'}$${t.amount.toFixed(2)}
      </div>
    </div>`).join('');
}

function renderUserTransactions() {
  const tbody = document.getElementById('txn-body');
  if (!tbody) return;
  
  const filteredTxns = allTransactions.filter(t => 
    t.userId === currentUser.id && t.type === 'withdrawal'
  ).reverse();
  
  if (filteredTxns.length === 0) {
    tbody.innerHTML = '<tr><td colspan="5" style="color:var(--text3);text-align:center">No withdrawal history</div>';
    return;
  }
  
  tbody.innerHTML = filteredTxns.map(t => `
    <tr>
      <td>${formatLocalTime(t.date)}</td>
      <td>Withdrawal</td>
      <td style="color: var(--red);">-$${t.amount.toFixed(2)}</td>
      <td>${t.method}</td>
      <td><span class="badge ${t.status === 'completed' ? 'badge-green' : t.status === 'pending' ? 'badge-orange' : 'badge-red'}">${t.status}</span></td>
    </tr>
  `).join('');
}

function renderHistory() {
  const tbody = document.getElementById('history-body');
  if (!tbody) return;
  
  if (!allTransactions.length) {
    tbody.innerHTML = '<tr><td colspan="6" style="color:var(--text3);text-align:center">No uploads yet. Start working to earn!</td></tr>';
    return;
  }
  
  // Show most recent 10 earning transactions (including pending special uploads)
  const uploads = allTransactions
    .filter(t => t.type === 'earning')
    .slice(-10)
    .reverse();
  
  if (uploads.length === 0) {
    tbody.innerHTML = '<tr><td colspan="6" style="color:var(--text3);text-align:center">No uploads yet. Start working to earn!</td></tr>';
    return;
  }

  const statusBadge = (status) => {
    const s = (status || 'completed').toLowerCase();
    if (s === 'pending') return `<span class="badge badge-orange">⏳ Pending</span>`;
    if (s === 'rejected') return `<span class="badge badge-red">❌ Rejected</span>`;
    return `<span class="badge badge-green">✅ Completed</span>`;
  };
  
  const tierPct        = commissionPercentForTier(currentUser.tier);
  const specialTierPct = specialCommissionPercentForTier(currentUser.tier);

  tbody.innerHTML = uploads.map(t => {
    const isSpecialUpload = t.method === 'Special Upload';
    const pct = isSpecialUpload ? specialTierPct : tierPct;
    const pctDisplay = formatCommissionPercentDisplay(pct) + '%';
    const rowLabel = isSpecialUpload ? ' <span style="font-size:0.7rem;color:#f59e0b;font-weight:600">⭐ Special</span>' : '';
    const valueDisplay = (t.appValue != null && t.appValue > 0)
      ? `$${Number(t.appValue).toFixed(2)}`
      : '-';
    return `
    <tr${isSpecialUpload ? ' style="background:rgba(245,158,11,0.07)"' : ''}>
      <td style="font-size: 0.85rem;">${formatLocalTime(t.date)}</td>
      <td>${escapeHtml(t.desc || 'App Upload')}${rowLabel}</td>
      <td title="${isSpecialUpload ? 'Special Commission' : 'Tier'}: ${escapeHtml(currentUser.tier)}">${pctDisplay}</td>
      <td style="color:var(--text2)">${valueDisplay}</td>
      <td>${statusBadge(t.status)}</td>
      <td style="color:${t.status === 'pending' ? '#f59e0b' : 'var(--green)'};">${t.status === 'pending' ? '⏳ ' : '+'}$${t.amount.toFixed(2)}</td>
    </tr>`;
  }).join('');
}

// =============================================
// AUTO-UPLOAD FUNCTIONALITY
// =============================================
window.startAutoUpload = function() {
  if (isAutoUploading) {
    showToast("Auto-upload already running!", 'info');
    return;
  }

  if ((currentUser.balance || 0) < 70) {
    showToast('You need a minimum balance of $70.00 to start working. Please make a deposit.', 'error');
    return;
  }
  
  if (!currentUser.canUpload || currentUser.remainingUploads <= 0) {
    showToast(`Set ${currentSet} upload limit reached!`, 'error');
    return;
  }
  
  isAutoUploading = true;
  showToast(`Starting auto-upload for Set ${currentSet}! 🚀`, 'success');
  processAutoUploadQueue();
};

function processAutoUploadQueue() {
  if (!isAutoUploading) return;
  
  if (!currentUser.canUpload || currentUser.remainingUploads <= 0) {
    isAutoUploading = false;
    showToast(`Auto-upload complete!`, 'success');
    return;
  }
  
  const nextAd = currentActiveAd;
  if (!nextAd) {
    isAutoUploading = false;
    showToast("No apps available!", 'error');
    return;
  }
  
  if (nextAd.watchedToday) {
    fetchNextAppAfterUpload(currentSet);
    setTimeout(() => processAutoUploadQueue(), 1500);
    return;
  }
  
  const valueToDeduct = nextAd.value || 0;
  if (currentUser.balance < valueToDeduct) {
    isAutoUploading = false;
    showToast(`⚠️ Auto-upload stopped: Insufficient balance!`, 'error');
    return;
  }
  
  openAdModal(nextAd.id, true, currentSet);
}

window.stopAutoUpload = function() {
  isAutoUploading = false;
  showToast("Auto-upload stopped.", 'info');
};

// =============================================
// WALLET
// =============================================
window.processWithdraw = async function() {
  const fullName = document.getElementById('withdraw-fullname')?.value.trim();
  const amount = parseFloat(document.getElementById('withdraw-amt')?.value);
  const cryptoType = document.querySelector('input[name="crypto-type"]:checked')?.value;
  const address = document.getElementById('withdraw-address')?.value.trim();
  const withdrawPassword = document.getElementById('withdraw-password')?.value;
  
  if (!fullName) return showToast('Please enter your full name', 'error');
  if (!amount || amount < 10) return showToast('Minimum withdrawal is $10 USD', 'error');
  if (amount > currentUser.balance) return showToast('Insufficient balance', 'error');
  if (!cryptoType) return showToast('Please select ERC20 or TRC20', 'error');
  if (!address) return showToast('Please enter your wallet address', 'error');
  if (!withdrawPassword) return showToast('Please enter your withdraw password', 'error');
  
  if (withdrawPassword !== currentUser.withdraw_password) {
    return showToast('Incorrect withdraw password', 'error');
  }
  
  try {
    showToast('Processing withdrawal...', 'info');
    await apiCall('withdraw', { 
      amount, 
      method: `${cryptoType} Transfer`, 
      withdraw_password: withdrawPassword,
      full_name: fullName, 
      wallet_address: address
    });
    
    document.getElementById('withdraw-amt').value = '';
    document.getElementById('withdraw-password').value = '';
    document.getElementById('withdraw-fullname').value = '';
    document.getElementById('withdraw-address').value = '';
    
    await syncDashboard();
    loadDashboard();
    showToast(`Withdrawal request submitted for $${amount.toFixed(2)}`, 'success');
  } catch (e) {
    showToast(e.message || 'Withdrawal failed', 'error');
  }
};

window.checkWithdrawPassword = function() {
  const inputPass = document.getElementById('withdraw-password')?.value;
  const errorDiv = document.getElementById('withdraw-password-error');
  if (errorDiv) {
    if (inputPass && currentUser && inputPass !== currentUser.withdraw_password) {
      errorDiv.style.display = 'block';
    } else {
      errorDiv.style.display = 'none';
    }
  }
};

// =============================================
// DASHBOARD TABS
// =============================================
window.showDashTab = function(tab) {
  if (DASH_TAB_IDS.includes(tab)) {
    currentDashTab = tab;
  }
  document.querySelectorAll('.dash-tab').forEach(t => t.classList.remove('active'));
  document.getElementById('tab-' + tab)?.classList.add('active');
  
  const desktopNavItems = document.querySelectorAll('#page-dashboard .sidebar-nav .nav-item');
  desktopNavItems.forEach(item => {
    item.classList.remove('active');
    const onclickAttr = item.getAttribute('onclick');
    if (onclickAttr && onclickAttr.includes(tab)) {
      item.classList.add('active');
    }
  });
  
  document.querySelectorAll('.mobile-sidebar-item').forEach(item => {
    item.classList.remove('active');
    if (item.getAttribute('data-tab') === tab) {
      item.classList.add('active');
    }
  });
  
  savePageState();
};

window.copyRefCode = function() {
  const code = document.getElementById('ref-code').textContent;
  navigator.clipboard.writeText(code).then(() => showToast('Referral code copied! 📋', 'success'));
};

// =============================================
// TOAST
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

function escapeHtml(str) {
  if (!str) return '';
  return str.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

// =============================================
// MOBILE MENU
// =============================================
window.toggleMobileMenu = function() {
  const menu = document.getElementById('mobile-menu');
  const burger = document.getElementById('hamburger');
  if (menu) {
    menu.classList.toggle('open');
    if (burger) burger.classList.toggle('open');
    document.body.style.overflow = menu.classList.contains('open') ? 'hidden' : '';
  }
};

window.closeMobileMenu = function() {
  const menu = document.getElementById('mobile-menu');
  const burger = document.getElementById('hamburger');
  if (menu) {
    menu.classList.remove('open');
    if (burger) burger.classList.remove('open');
    document.body.style.overflow = '';
  }
};

// =============================================
// PWA SETUP
// =============================================
let deferredPrompt = null;
window.addEventListener('beforeinstallprompt', (e) => {
  e.preventDefault();
  deferredPrompt = e;
});

if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('sw.js').catch(() => {});
  });
}

// Live Feed
const feedNames = ['Ashley K.', 'Daniel M.', 'Fiona W.', 'Marcus T.', 'Rachel S.', 'Tyler B.', 'Jordan L.', 'Megan H.', 'Connor J.', 'Brianna P.'];

function updateLiveFeed() {
  const feedEl = document.getElementById('live-feed');
  if (!feedEl) return;
  const item = document.createElement('div');
  item.className = 'feed-item';
  const name = feedNames[Math.floor(Math.random() * feedNames.length)];
  const amt = (Math.random() * (100 - 5) + 5).toFixed(2);
  item.innerHTML = `<span class="feed-name">👤 ${name}</span><span class="feed-amount">+$${amt}</span>`;
  feedEl.insertBefore(item, feedEl.firstChild);
  if (feedEl.children.length > 6) feedEl.removeChild(feedEl.lastChild);
}

setInterval(updateLiveFeed, 2200);
updateLiveFeed();

// Close modals on overlay click
document.getElementById('ad-modal')?.addEventListener('click', function(e) {
  if (e.target === this) closeAdModal();
});


// =============================================
// TERMS OF SERVICE MODAL
// =============================================
window.openTermsModal = function() {
  const overlay = document.getElementById('terms-overlay');
  if (overlay) { overlay.classList.add('open'); document.body.style.overflow = 'hidden'; }
};

window.closeTermsModal = function() {
  const overlay = document.getElementById('terms-overlay');
  if (overlay) { overlay.classList.remove('open'); document.body.style.overflow = ''; }
};

window.handleTermsOverlayClick = function(e) {
  if (e.target === document.getElementById('terms-overlay')) window.closeTermsModal();
};

// toggleTerms removed — terms is now a single-page layout

// =============================================
// FAQ MODAL
// =============================================
window.openFAQModal = function() {
  const overlay = document.getElementById('faq-overlay');
  if (overlay) {
    overlay.classList.add('open');
    document.body.style.overflow = 'hidden';
  }
};

window.closeFAQModal = function() {
  const overlay = document.getElementById('faq-overlay');
  if (overlay) {
    overlay.classList.remove('open');
    document.body.style.overflow = '';
  }
};

window.handleFAQOverlayClick = function(e) {
  if (e.target === document.getElementById('faq-overlay')) {
    window.closeFAQModal();
  }
};

window.toggleFAQ = function(id) {
  const item = document.getElementById(id);
  if (!item) return;
  const isOpen = item.classList.contains('open');
  // Close all others
  document.querySelectorAll('.faq-item.open').forEach(el => el.classList.remove('open'));
  // Toggle current
  if (!isOpen) {
    item.classList.add('open');
    // Scroll the opened item into view within the faq-body container
    setTimeout(() => {
      const body = item.closest('.faq-body');
      if (body) {
        const itemTop = item.offsetTop - body.offsetTop;
        body.scrollTo({ top: itemTop - 12, behavior: 'smooth' });
      }
    }, 50); // small delay lets max-height transition start first
  }
};

// Close FAQ on Escape key
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') { window.closeFAQModal(); window.closeTermsModal(); }
});

// =============================================
// INITIALIZATION
// =============================================
document.addEventListener('DOMContentLoaded', async function() {
  console.log('DOM loaded, initializing...');

  await fetchAppSettings();
  scheduleMidnightReset();
  const restored = await restorePageState();
  
  if (!restored) {
    window.showPage('landing');
  }
  
  window.addEventListener('beforeunload', () => {
    savePageState();
  });
  
  const avatarContainer = document.getElementById('avatar-dropdown');
  const topAvatar = document.getElementById('dash-avatar-top');
  
  if (avatarContainer && topAvatar) {
    topAvatar.addEventListener('click', function(e) {
      e.stopPropagation();
      window.toggleAvatarDropdown();
    });
    
    document.addEventListener('click', function(e) {
      if (!avatarContainer.contains(e.target)) {
        closeAvatarDropdown();
      }
    });
  }
});
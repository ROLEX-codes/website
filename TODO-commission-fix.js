// Temporary hotfix script - run this in browser console on dashboard to test/fix history render
// Paste & run after login to dashboard

function fixHistoryColumn() {
  const tbody = document.getElementById('history-body');
  if (!tbody || !currentUser) return console.log('No history table or user data');
  
  const tierPct = commissionPercentForTier(currentUser.tier);
  const pctStr = formatCommissionPercentDisplay(tierPct) + '%';
  
  const rows = tbody.querySelectorAll('tr');
  rows.forEach(row => {
    const cells = row.querySelectorAll('td');
    if (cells.length >= 5) {
      // App column (index 1) keep as is, Task/Commission column (index 2) → %
      cells[2].textContent = pctStr;
      cells[2].title = `Tier: ${currentUser.tier} (${tierPct}%)`;
    }
  });
  
  console.log('✅ History Commission(%) column fixed:', pctStr);
}

// Run fix
fixHistoryColumn();


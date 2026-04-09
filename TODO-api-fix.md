# Fix api.php Column Mismatches + Case Syntax (value vs pay + switch)
Status: 🔄 Plan approved. Step-by-step progress.

## Steps:
- [x] 1. Create TODO-api-fix.md (done)
- [x] 2. Apply column edits (seed/format_ad_for_ui/get_dashboard/admin_add_ad/watch_ad_complete)
- [x] 3. Fix case syntax errors (standard switch format, add break;)
- [ ] 4. Recreate DB: `mysql -u root -p adpay < schema.sql`
- [ ] 5. Test: register/login/dashboard/ad watch (no PHP errors)
- [ ] 6. Verify error_log clean
- [ ] 7. attempt_completion

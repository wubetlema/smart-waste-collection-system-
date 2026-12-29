/**
 * i18n.js — SmartWaste Kombolcha
 *
 * Minimal, zero-dependency translation module.
 *
 * Usage in HTML:
 *   <!-- text content -->
 *   <h1 data-i18n="hero.title"></h1>
 *
 *   <!-- placeholder attribute -->
 *   <input data-i18n-placeholder="login.email_placeholder" />
 *
 *   <!-- aria-label attribute -->
 *   <button data-i18n-aria="nav.toggle_sidebar"></button>
 *
 *   <!-- title attribute -->
 *   <span data-i18n-title="status.bin_full"></span>
 *
 * Usage in JS:
 *   I18n.t('login.sign_in')           // → "Sign In" or "ግባ"
 *   I18n.t('errors.required', {field: 'Email'})  // supports {placeholder} replacement
 *
 * Locale is stored in localStorage key "swk_locale".
 * Switching locale calls I18n.setLocale('am') and re-applies all translations.
 */

const I18n = (() => {
  // ── Supported locales ──────────────────────────────────────────────────
  const LOCALES = ['en', 'am'];
  const STORAGE_KEY = 'swk_locale';
  const DEFAULT = 'en';

  // ── Translation dictionaries ───────────────────────────────────────────
  const translations = {

    // ════════════════════════════════════════════════════════════════════
    //  ENGLISH
    // ════════════════════════════════════════════════════════════════════
    en: {

      // ── Global / shared ──────────────────────────────────────────────
      'app.name': 'SmartWaste Kombolcha',
      'app.tagline': 'Smart City Initiative',
      'lang.toggle': 'አማርኛ',
      'lang.current': 'EN',
      'nav.home': 'Home',
      'nav.features': 'Features',
      'nav.how_it_works': 'How It Works',
      'nav.stats': 'Statistics',
      'nav.contact': 'Contact',
      'nav.login': 'Login',
      'nav.register': 'Register',
      'nav.logout': 'Logout',
      'nav.toggle_sidebar': 'Toggle navigation',
      'nav.back_home': '← Back to Home',
      'common.loading': 'Loading…',
      'common.refresh': 'Refresh',
      'common.save': 'Save',
      'common.cancel': 'Cancel',
      'common.close': 'Close',
      'common.submit': 'Submit',
      'common.delete': 'Delete',
      'common.edit': 'Edit',
      'common.view': 'View',
      'common.yes': 'Yes',
      'common.retry': 'Retry',
      'common.previous': 'Previous',
      'common.next': 'Next',
      'common.search': 'Search',
      'common.status': 'Status',
      'common.date': 'Date',
      'common.bin': 'Bin',
      'common.route': 'Route',
      'common.collector': 'Collector',
      'common.weight': 'Weight',
      'common.location': 'Location',
      'common.resolve': 'Resolve',
      'common.reject': 'Reject',
      'common.assign': 'Assign',
      'common.approve': 'Approve',
      'common.start': 'Start',
      'common.complete': 'Complete',
      'common.missed': 'Missed',
      'common.no': 'No',
      'common.or': 'or',
      'common.and': 'and',
      'common.kg': 'kg',
      'common.optional': 'optional',
      'common.required_field': 'This field is required.',
      'common.error_generic': 'Something went wrong. Please try again.',

      // ── Landing page ─────────────────────────────────────────────────
      'hero.badge': 'Smart City Initiative',
      'hero.title': 'Smart Waste Collection',
      'hero.city': 'Kombolcha City',
      'hero.description': 'A modern, technology-driven waste management system designed to keep Kombolcha clean, efficient, and environmentally sustainable.',
      'hero.cta_start': 'Get Started',
      'hero.cta_how': 'How It Works',
      'hero.bins': 'Registered Bins',
      'hero.collectors': 'Collectors',
      'hero.citizens': 'Citizens',
      'features.heading': 'Waste Collection Tools for Kombolcha',
      'features.subtitle': 'Tools for residents, collectors, and administrators to coordinate waste collection.',
      'features.smart_bin': 'Smart-Bin Fill Updates',
      'features.smart_bin_desc': 'Registered IoT bins submit fill-level readings. Administrators review levels and identify bins needing attention.',
      'features.route': 'Route & Stop Management',
      'features.route_desc': 'Administrators assign collectors to routes and set the bin visit order.',
      'features.alerts': 'Citizen Alerts & Reporting',
      'features.alerts_desc': 'Residents report overflowing bins, missed pickups, and illegal dumping directly from their phones.',
      'features.analytics': 'Analytics Dashboard',
      'features.analytics_desc': 'Reports show collection trends, zone comparisons, collector tasks, and recorded waste types.',
      'features.map': 'Bin & Route Map',
      'features.map_desc': 'View mapped bin locations and help collectors follow their assigned route stops.',
      'features.recycling': 'Waste-Type Reporting',
      'features.recycling_desc': 'Collection records track waste weight by category: general, recyclable, organic, or hazardous.',
      'how.badge': 'Process',
      'how.heading': 'How It Works',
      'how.subtitle': 'Simple, efficient, and transparent waste management for everyone.',
      'how.step1_title': 'Citizen Reports',
      'how.step1_desc': 'Residents register and report waste issues or request pickups through the portal.',
      'how.step2_title': 'Admin Processes',
      'how.step2_desc': 'Admin reviews reports and assigns field work to collectors and their routes.',
      'how.step3_title': 'Collector Dispatched',
      'how.step3_desc': 'Waste collectors follow their assigned routes and mark bins as collected.',
      'stats.heading': 'System Statistics',
      'stats.bins': 'Registered Bins',
      'stats.collectors': 'Active Collectors',
      'stats.citizens': 'Registered Citizens',
      'stats.zones': 'City Zones Covered',
      'stats.note': 'Statistics reflect current records in the system database.',
      'contact.badge': 'Contact',
      'contact.heading': 'Get In Touch',
      'contact.subtitle': "Have questions or feedback? We'd love to hear from you.",
      'contact.name': 'Full Name',
      'contact.email': 'Email',
      'contact.subject': 'Subject',
      'contact.message': 'Message',
      'contact.send': 'Send Message',
      'contact.delivery_note': 'Messages are delivered after the city configures a verified support mailbox.',
      'footer.tagline': 'A smart city initiative to modernize waste collection and management in Kombolcha, Ethiopia. Cleaner city, better future.',
      'footer.quick_links': 'Quick Links',
      'footer.contact_info': 'Contact Info',
      'footer.follow': 'Follow Us',
      'footer.location': 'Kombolcha, Amhara, Ethiopia',
      'footer.contact_via_form': 'Use the contact form to send a message.',
      'footer.copyright': '© 2026 SmartWaste Kombolcha. All rights reserved. | Kombolcha City Administration',

      // ── Login ────────────────────────────────────────────────────────
      'login.heading': 'SmartWaste Kombolcha',
      'login.subheading': 'Sign in to your account',
      'login.email': 'Email Address',
      'login.email_placeholder': 'your@email.com',
      'login.password': 'Password',
      'login.password_placeholder': '••••••••',
      'login.toggle_password': 'Toggle password visibility',
      'login.remember_me': 'Remember me',
      'login.forgot_password': 'Forgot password?',
      'login.sign_in': 'Sign In',
      'login.signing_in': 'Signing in…',
      'login.no_account': "Don't have an account?",
      'login.register_link': 'Register here',
      'login.reset_heading': 'Reset Password',
      'login.reset_email_placeholder': 'Enter your email',
      'login.reset_send': 'Send',
      'login.reset_sending': 'Sending…',
      'login.reset_sent': 'If an active account matches that address, a reset link has been sent.',
      'login.too_many_attempts': 'Too many failed attempts. Locked for {secs} seconds.',
      'login.rate_limited': 'Too many attempts. Please wait {secs} seconds.',
      'login.failed': 'Login failed. Please check your credentials.',
      'login.unexpected': 'Unexpected server response. Please try again.',
      'login.reset_email_required': 'Enter your email first.',
      'login.reset_unavailable': 'Unable to request a password reset. Try again later.',
      'login.validation.email': 'Enter a valid email address.',
      'login.validation.password': 'Enter your password.',
      'login.session_expired': 'Your session has expired. Please sign in again.',

      // ── Register ─────────────────────────────────────────────────────
      'register.heading': 'Create Account',
      'register.subheading': 'Register as a citizen of Kombolcha. Collector accounts are created by the administrator.',
      'register.first_name': 'First Name',
      'register.first_name_placeholder': 'Abebe',
      'register.last_name': 'Last Name',
      'register.last_name_placeholder': 'Kebede',
      'register.email': 'Email Address',
      'register.phone': 'Phone Number',
      'register.phone_hint': 'Ethiopian: +251 or 09XX',
      'register.phone_placeholder': '+251 9XX XXX XXX',
      'register.phone_format': 'Format: +251911234567 or 0911234567',
      'register.zone': 'Zone / Area',
      'register.zone_loading': 'Loading zones…',
      'register.zone_select': 'Select your zone',
      'register.zone_unavailable': 'Zones unavailable. Reload to try again.',
      'register.password': 'Password',
      'register.password_placeholder': 'Min. 8 characters, include letters and numbers',
      'register.confirm_password': 'Confirm Password',
      'register.confirm_placeholder': 'Repeat password',
      'register.terms': 'I agree to the {terms} and {privacy}',
      'register.terms_link': 'Terms of Service',
      'register.privacy_link': 'Privacy Policy',
      'register.submit': 'Create Account',
      'register.creating': 'Creating account…',
      'register.have_account': 'Already have an account?',
      'register.sign_in_link': 'Sign in',
      'register.pw_weak': 'Weak',
      'register.pw_fair': 'Fair',
      'register.pw_good': 'Good',
      'register.pw_strong': 'Strong',
      'register.err.first_name': 'First name is required.',
      'register.err.last_name': 'Last name is required.',
      'register.err.email': 'Email is required.',
      'register.err.zone': 'Please select your zone.',
      'register.err.phone': 'Enter a valid Ethiopian phone number (e.g. +251911234567 or 0911234567).',
      'register.err.password_length': 'Password must be at least 8 characters.',
      'register.err.password_chars': 'Password must contain letters and numbers.',
      'register.err.confirm': 'Passwords do not match.',
      'register.err.terms': 'You must agree to the Terms of Service.',
      'register.pending_success': 'Registration received. Your account is pending administrator approval. You can sign in after it is approved.',
      'register.failed': 'Registration failed. Please try again.',

      // ── Reset password ───────────────────────────────────────────────
      'reset.heading': 'Reset Your Password',
      'reset.subheading': 'Enter your new password below.',
      'reset.new_password': 'New Password',
      'reset.confirm_password': 'Confirm New Password',
      'reset.submit': 'Reset Password',
      'reset.submitting': 'Resetting…',
      'reset.success': 'Password reset successfully. You can now sign in.',
      'reset.link_expired': 'This reset link has expired or is invalid.',

      // ── Citizen dashboard ────────────────────────────────────────────
      'citizen.welcome': 'Welcome',
      'citizen.sidebar.home': 'Home',
      'citizen.sidebar.report': 'Report Issue',
      'citizen.sidebar.my_reports': 'My Reports',
      'citizen.sidebar.nearby': 'Nearby Bins',
      'citizen.sidebar.schedule': 'Schedule',
      'citizen.sidebar.profile': 'My Profile',
      'citizen.sidebar.tips': 'Eco Tips',
      'citizen.next_pickup': 'Next Pickup',
      'citizen.no_pickup': 'No upcoming pickup scheduled.',
      'citizen.nearby_bins': 'Nearby Bins',
      'citizen.my_reports': 'My Reports',
      'citizen.report_issue': 'Report an Issue',
      'citizen.report_type': 'Issue Type',
      'citizen.report_location': 'Location Description',
      'citizen.report_description': 'Description',
      'citizen.report_priority': 'Priority',
      'report.filter.all_priorities': 'All priorities',
      'report.filter.from': 'From date',
      'report.filter.to': 'To date',
      'report.priority.low': 'Low',
      'report.priority.medium': 'Medium',
      'report.priority.high': 'High',
      'citizen.report_submit': 'Submit Report',
      'citizen.report_submitting': 'Submitting…',

      // ── Collector dashboard ──────────────────────────────────────────
      'collector.sidebar.route': "Today's Route",
      'collector.sidebar.tasks': 'Task Checklist',
      'collector.sidebar.deliveries': 'Waste Deliveries',
      'collector.sidebar.reports': 'Assigned Reports',
      'collector.sidebar.notifications': 'Notifications',
      'collector.sidebar.history': 'History',
      'collector.sidebar.offline': 'Offline Queue',
      'collector.sidebar.profile': 'My Profile',
      'collector.stat.assigned': 'Bins Assigned',
      'collector.route.select': 'Select route',
      'collector.route.choose': 'Choose a route',
      'collector.route.none': 'No route',
      'collector.stat.collected': 'Collected Today',
      'collector.stat.remaining': 'Remaining',
      'collector.stat.distance': 'Route Distance',
      'collector.route_map': 'Route Map',
      'collector.route_info': 'Route Information',
      'collector.checklist': 'Bin Collection Checklist',
      'collector.collect_btn': 'Collect',
      'collector.tasks.none': 'No assigned collection tasks.',
      'collector.tasks.cached': 'Showing cached tasks (offline)',
      'collector.modal.title': 'Log Collection',
      'collector.modal.bin': 'Bin',
      'collector.modal.waste_type': 'Waste type',
      'collector.modal.weight': 'Waste Weight (kg)',
      'collector.modal.notes': 'Notes',
      'collector.modal.confirm': 'Mark as Collected',
      'collector.modal.offline_info': 'You are offline. This collection will be saved locally and uploaded automatically when you reconnect.',
      'collector.history': 'Collection History',
      'collector.offline_queue': 'Offline Collection Queue',
      'collector.sync_now': 'Sync now',
      'collector.offline.empty': 'No queued collections. Everything is in sync.',
      'collector.offline.description': 'Collections recorded while offline are listed here. They upload automatically when connectivity returns.',
      'collector.offline.recorded_at': 'Recorded at',
      'collector.offline.bin': 'Bin',
      'collector.offline.waste_type': 'Waste type',
      'collector.offline.weight': 'Weight',
      'collector.offline.status': 'Status',
      'collector.offline.status.pending': 'Pending',
      'collector.offline.status.synced': 'Synced',
      'collector.offline.status.conflict': 'Conflict',
      'collector.offline.status.failed': 'Failed',
      'collector.offline.message': 'Message',
      'collector.offline.retry': 'Retry',
      'collector.offline.remove': 'Remove from local queue',
      'collector.offline.removed': 'Record removed from local queue.',
      'collector.offline.retry_ready': 'Record queued for retry.',
      'collector.offline.retry_error': 'Unable to retry this record.',
      'collector.offline.sync_empty': 'Nothing to sync — queue is empty.',
      'collector.offline.try_sync': 'Try sync',
      'collector.offline.banner': 'You are offline. Tasks are shown from local cache. Collections will be queued and synced when connectivity returns.',
      'offline.label': 'You are offline.',
      'collector.offline.sync_complete': 'Sync complete: {summary}.',
      'collector.offline.synced_count': '{count} record(s) uploaded',
      'collector.offline.conflict_count': '{count} conflict(s) — already collected on another device',
      'collector.offline.failed_count': '{count} permanently rejected',
      'collector.reports.view_photo': 'View photo',
      'collector.reports.hide_photo': 'Hide photo',
      'collector.reports.photo_alt': 'Photo attached to report {ref}',
      'collector.delivery.capacity_title': 'Confirm over-capacity delivery',
      'collector.delivery.capacity_warning': 'This delivery would put the center over its configured capacity ({capacity} kg capacity; {projected} kg after delivery).',
      'collector.delivery.confirm_over': 'Record over-capacity delivery',
      'collector.delivery.discrepancy': 'Variance {difference} kg',
      'collector.on_duty': 'On Duty',
      'collector.no_route': 'No active route assigned to you. Contact your administrator.',

      // ── Admin dashboard ──────────────────────────────────────────────
      'admin.sidebar.overview': 'Overview',
      'admin.sidebar.bins': 'Waste Bins',
      'admin.sidebar.collectors': 'Collectors',
      'admin.sidebar.routes': 'Routes',
      'admin.sidebar.tasks': 'Collection Tasks',
      'admin.sidebar.vehicles': 'Vehicles',
      'admin.sidebar.reports': 'Reports',
      'admin.sidebar.disposal': 'Disposal Centers',
      'admin.sidebar.schedule': 'Schedule',
      'admin.sidebar.zones': 'Zones',
      'admin.sidebar.citizens': 'Citizens',
      'admin.sidebar.analytics': 'Analytics',
      'admin.sidebar.recycling': 'Recycling',
      'admin.sidebar.settings': 'Settings',
      'admin.sidebar.notifications': 'Notifications',
      'admin.citizen.approved': 'Citizen account approved.',
      'admin.citizen.email_queued': 'Approval email was queued for delivery; delivery is not yet confirmed.',
      'admin.citizen.email_not_configured': 'Email delivery is not configured; no approval email was sent.',
      'admin.citizen.email_sent': 'Approval email was sent.',
      'admin.citizen.email_failed': 'Approval was saved, but the approval email could not be queued.',
      'admin.citizen.email_unknown': 'Approval was saved, but the email delivery status is unavailable.',
      'admin.overdue.title': 'Overdue collection tasks',
      'admin.overdue.limit': 'Showing up to 100 overdue tasks ({count} total).',

      // ── Waste types ──────────────────────────────────────────────────
      'waste.general': 'General',
      'waste.recyclable': 'Recyclable',
      'waste.organic': 'Organic',
      'waste.hazardous': 'Hazardous',

      // ── Bin statuses ─────────────────────────────────────────────────
      'bin.status.active': 'Active',
      'bin.status.full': 'Full',
      'bin.status.damaged': 'Damaged',
      'bin.status.inactive': 'Inactive',

      // ── Task statuses ────────────────────────────────────────────────
      'task.status.pending': 'Pending',
      'task.status.assigned': 'Assigned',
      'task.status.in_progress': 'In Progress',
      'task.status.completed': 'Completed',
      'task.status.missed': 'Missed',
      'task.status.cancelled': 'Cancelled',
      'account.status.active': 'Active',
      'account.status.inactive': 'Inactive',
      'account.status.suspended': 'Suspended',
      'account.status.pending': 'Pending',
      'report.status.pending': 'Pending',
      'report.status.in_progress': 'In Progress',
      'report.status.resolved': 'Resolved',
      'report.status.rejected': 'Rejected',
      'report.submit.select_type': 'Please select an issue type.',
      'report.submit.location': 'Location is required.',
      'report.submit.description': 'Description is required.',
      'report.submit.photo_type': 'Only JPEG, PNG, or WebP images are allowed.',
      'report.submit.photo_size': 'Photo must be smaller than 5 MB.',
      'report.submit.submitting': 'Submitting…',
      'report.submit.failed': 'Submission failed. Please try again.',
      'report.submit.success': 'Report submitted! Reference: {ref}. You can track it in My Reports.',
      'report.photo.view': 'View photograph',
      'report.photo.hide': 'Hide photograph',
      'report.photo.title': 'Private report photograph',
      'report.photo.alt': 'Photograph attached to report {ref}',
      'report.photo.loading': 'Loading private photograph…',
      'report.photo.unavailable': 'Photograph unavailable or access denied.',
      'report.action.view': 'View',
      'report.action.assigned': 'Assigned',
      'citizen.timeline.review': 'Under Review',
      'citizen.timeline.assigned': 'Assigned to Collector',

      // ── Report issue types ───────────────────────────────────────────
      'report.type.overflowing_bin': 'Overflowing Bin',
      'report.type.missed_pickup': 'Missed Pickup',
      'report.type.illegal_dumping': 'Illegal Dumping',
      'report.type.damaged_bin': 'Damaged Bin',
      'report.type.bad_odor': 'Bad Odor',
      'report.type.other': 'Other',

      // ── Days of week ─────────────────────────────────────────────────
      'day.monday': 'Monday',
      'day.tuesday': 'Tuesday',
      'day.wednesday': 'Wednesday',
      'day.thursday': 'Thursday',
      'day.friday': 'Friday',
      'day.saturday': 'Saturday',
      'day.sunday': 'Sunday',

      // ── Notifications ────────────────────────────────────────────────
      'notifications.mark_all_read': 'Mark all read',
      'notifications.none': 'No notifications yet.',
      'notifications.unread': 'unread',

      // ── Application update banner ───────────────────────────────────
      'update.banner_message': 'A new SmartWaste version is available. Save your work before updating.',
      'update.now': 'Update now',
      'update.updating': 'Updating…',
      'update.later': 'Later',

      // ── Pagination controls ─────────────────────────────────────────
      'pagination.aria': 'Pagination',
      'pagination.previous': 'Previous',
      'pagination.next': 'Next',
      'pagination.page_info': 'Page {page} of {last}',
    },

    // ════════════════════════════════════════════════════════════════════
    //  AMHARIC (አማርኛ)
    // ════════════════════════════════════════════════════════════════════
    am: {

      // ── Global / shared ──────────────────────────────────────────────
      'app.name': 'ስማርትዌስት ቆምቦልቻ',
      'app.tagline': 'የዘመናዊ ከተማ ተነሳሽነት',
      'lang.toggle': 'English',
      'lang.current': 'አማ',
      'nav.home': 'መነሻ',
      'nav.features': 'ባህሪያት',
      'nav.how_it_works': 'እንዴት ይሰራል',
      'nav.stats': 'ስታቲስቲክስ',
      'nav.contact': 'አድራሻ',
      'nav.login': 'ግባ',
      'nav.register': 'ተመዝገብ',
      'nav.logout': 'ውጣ',
      'nav.toggle_sidebar': 'የጎን ምናሌን ቀያይር',
      'nav.back_home': '← ወደ መነሻ ተመለስ',
      'common.loading': 'በመጫን ላይ…',
      'common.refresh': 'አድስ',
      'common.save': 'አስቀምጥ',
      'common.cancel': 'ሰርዝ',
      'common.close': 'ዝጋ',
      'common.submit': 'ላክ',
      'common.delete': 'አጥፋ',
      'common.edit': 'አርትዕ',
      'common.view': 'ተመልከት',
      'common.yes': 'አዎ',
      'common.retry': 'እንደገና ሞክር',
      'common.previous': 'ቀዳሚ',
      'common.next': 'ቀጣይ',
      'common.search': 'ፈልግ',
      'common.status': 'ሁኔታ',
      'common.date': 'ቀን',
      'common.bin': 'ኮንቴነር',
      'common.route': 'መንገድ',
      'common.collector': 'ሰብሳቢ',
      'common.weight': 'ክብደት',
      'common.location': 'ቦታ',
      'common.resolve': 'ፍታ',
      'common.reject': 'ውድቅ አድርግ',
      'common.assign': 'መድብ',
      'common.approve': 'ፍቀድ',
      'common.start': 'ጀምር',
      'common.complete': 'ጨርስ',
      'common.missed': 'አልተሰበሰበም',
      'common.no': 'አይ',
      'common.or': 'ወይም',
      'common.and': 'እና',
      'common.kg': 'ኪ.ግ.',
      'common.optional': 'አማራጭ',
      'common.required_field': 'ይህ መስክ ያስፈልጋል።',
      'common.error_generic': 'ስህተት ተከስቷል። እባክዎ እንደገና ይሞክሩ።',

      // ── Landing page ─────────────────────────────────────────────────
      'hero.badge': 'የዘመናዊ ከተማ ተነሳሽነት',
      'hero.title': 'ዘመናዊ ቆሻሻ አሰባሰብ',
      'hero.city': 'ቆምቦልቻ ከተማ',
      'hero.description': 'ቆምቦልቻን ንፁህ፣ ቀልጣፋ እና አካባቢ ተስማሚ ለማድረግ የተነደፈ ዘመናዊ የቆሻሻ አስተዳደር ስርዓት።',
      'hero.cta_start': 'ጀምር',
      'hero.cta_how': 'እንዴት ይሰራል',
      'hero.bins': 'የተመዘገቡ ኮንቴነሮች',
      'hero.collectors': 'ሰብሳቢዎች',
      'hero.citizens': 'ዜጎች',
      'features.heading': 'ለቆምቦልቻ የቆሻሻ አሰባሰብ መሳሪያዎች',
      'features.subtitle': 'ለነዋሪዎች፣ ለሰብሳቢዎች እና ለአስተዳዳሪዎች የቆሻሻ አሰባሰብ ለማስተባበር የሚያስፈልጉ መሳሪያዎች።',
      'features.smart_bin': 'ስማርት ኮንቴነር የሙሌት ደረጃ ዝማኔ',
      'features.smart_bin_desc': 'የተመዘገቡ IoT ኮንቴነሮች የሙሌት ደረጃ ሪፖርት ያቀርባሉ። አስተዳዳሪዎች ደረጃዎቹን ይዳስሳሉ።',
      'features.route': 'የመንገድ እና ማቆሚያ አስተዳደር',
      'features.route_desc': 'አስተዳዳሪዎች ሰብሳቢዎችን ለመንገዶች ይመድባሉ እና ኮንቴነሮችን የሚጎበኙበትን ቅደምተከተል ያዘጋጃሉ።',
      'features.alerts': 'የዜጎች ማስጠንቀቂያ እና ሪፖርት',
      'features.alerts_desc': 'ነዋሪዎች ከሞሉ ኮንቴነሮች፣ ያልተሰበሰቡ ቆሻሻዎች እና ህገ ወጥ ቆሻሻ ወደ ስልካቸው ሪፖርት ያቀርባሉ።',
      'features.analytics': 'የትንታኔ ዳሽቦርድ',
      'features.analytics_desc': 'ሪፖርቶች የስብስብ አዝማሚያዎችን፣ የዞን ንፅፅሮችን፣ የሰብሳቢ ስራዎችን እና የቆሻሻ ዓይነቶችን ያሳያሉ።',
      'features.map': 'የኮንቴነር እና የመንገድ ካርታ',
      'features.map_desc': 'ኮንቴነሮችን ቦታ ይመልከቱ እና ሰብሳቢዎች የሚመደቡ ማቆሚያዎቻቸውን እንዲከተሉ ይርዱ።',
      'features.recycling': 'የቆሻሻ ዓይነት ሪፖርት',
      'features.recycling_desc': 'የስብስብ መዝገቦች ቆሻሻ ክብደትን በምድብ ይከታተላሉ፦ አጠቃላይ፣ ሊቀነስ የሚችል፣ ኦርጋኒክ ወይም አደገኛ።',
      'how.badge': 'ሂደት',
      'how.heading': 'እንዴት ይሰራል',
      'how.subtitle': 'ለሁሉም ሰው ቀላል፣ ቀልጣፋ እና ግልፅ የቆሻሻ አስተዳደር።',
      'how.step1_title': 'ዜጎች ሪፖርት ያቀርባሉ',
      'how.step1_desc': 'ነዋሪዎች ይመዘገባሉ እና የቆሻሻ ችግሮችን ወይም የማስወገጃ ጥያቄዎችን ያቀርባሉ።',
      'how.step2_title': 'አስተዳዳሪ ያስተናግዳል',
      'how.step2_desc': 'አስተዳዳሪ ሪፖርቶችን ይዳስሳል እና ለሰብሳቢዎች ሥራ ይመድባል።',
      'how.step3_title': 'ሰብሳቢ ይሰማራ',
      'how.step3_desc': 'ሰብሳቢዎች የሚመደቡ መንገዶቻቸውን ይከተሉ እና ኮንቴነሮችን እንደተሰበሰቡ ምልክት ያደርጋሉ።',
      'stats.heading': 'የስርዓት ስታቲስቲክስ',
      'stats.bins': 'የተመዘገቡ ኮንቴነሮች',
      'stats.collectors': 'ንቁ ሰብሳቢዎች',
      'stats.citizens': 'የተመዘገቡ ዜጎች',
      'stats.zones': 'የሚሸፈኑ የከተማ ዞኖች',
      'stats.note': 'ስታቲስቲክሱ በስርዓቱ ዳታቤዝ ውስጥ ያሉ ወቅታዊ መዝገቦችን ያሳያል።',
      'contact.badge': 'አድራሻ',
      'contact.heading': 'ያነጋግሩን',
      'contact.subtitle': 'ጥያቄ ወይም አስተያየት አለዎት? ሰምተን ደስ ይለናል።',
      'contact.name': 'ሙሉ ስም',
      'contact.email': 'ኢሜይል',
      'contact.subject': 'ርዕሰ ጉዳይ',
      'contact.message': 'መልዕክት',
      'contact.send': 'መልዕክት ላክ',
      'contact.delivery_note': 'ከተማዋ የተረጋገጠ ሜይልቦክስ ካዋቀረ በኋላ መልዕክቶች ይደርሳሉ።',
      'footer.tagline': 'ቆምቦልቻ ኢትዮጵያ ውስጥ ቆሻሻ አሰባሰብን ለዘመናዊ ለማድረግ የዘመናዊ ከተማ ተነሳሽነት። ንፁህ ከተማ፣ የተሻለ ወደፊት።',
      'footer.quick_links': 'ፈጣን ማስፈንጠሪያዎች',
      'footer.contact_info': 'የምርምር መረጃ',
      'footer.follow': 'ተከተሉን',
      'footer.location': 'ቆምቦልቻ፣ አማራ፣ ኢትዮጵያ',
      'footer.contact_via_form': 'መልዕክት ለመላክ የምርምር ቅጹን ይጠቀሙ።',
      'footer.copyright': '© 2026 ስማርትዌስት ቆምቦልቻ። መብቱ የተጠበቀ ነው። | የቆምቦልቻ ከተማ አስተዳደር',

      // ── Login ────────────────────────────────────────────────────────
      'login.heading': 'ስማርትዌስት ቆምቦልቻ',
      'login.subheading': 'ወደ መለያዎ ይግቡ',
      'login.email': 'ኢሜይል አድራሻ',
      'login.email_placeholder': 'your@email.com',
      'login.password': 'የሚስጥር ቁጥር',
      'login.password_placeholder': '••••••••',
      'login.toggle_password': 'ይዘት አሳይ/ደብቅ',
      'login.remember_me': 'አስታውሰኝ',
      'login.forgot_password': 'የሚስጥር ቁጥሬን ረሳሁ?',
      'login.sign_in': 'ግባ',
      'login.signing_in': 'በመግባት ላይ…',
      'login.no_account': 'መለያ የለዎትም?',
      'login.register_link': 'ይመዝገቡ',
      'login.reset_heading': 'የሚስጥር ቁጥር ዳግምስ',
      'login.reset_email_placeholder': 'ኢሜይልዎን ያስገቡ',
      'login.reset_send': 'ላክ',
      'login.reset_sending': 'በመላክ ላይ…',
      'login.reset_sent': 'አንቀሳቃሽ ሒሳብ ካላቸው፣ ማስፈጸሚያ ሊንክ ወደ ኢሜይልዎ ተልኳል።',
      'login.too_many_attempts': 'ብዙ ሙከራ። ለ {secs} ሰኮንድ ተቆልፎ ነው።',
      'login.rate_limited': 'ብዙ ሙከራ። {secs} ሰኮንድ ይጠብቁ።',
      'login.failed': 'መግቢያ አልተሳካም። ኢሜይልዎን እና የሚስጥር ቁጥርዎን ያረጋግጡ።',
      'login.unexpected': 'ያልተጠበቀ የአገልጋይ ምላሽ። እባክዎ እንደገና ይሞክሩ።',
      'login.reset_email_required': 'መጀመሪያ ኢሜይልዎን ያስገቡ።',
      'login.reset_unavailable': 'የይለፍ ቃል ዳግም ማስጀመር መጠየቅ አልተቻለም። ቆይተው ይሞክሩ።',
      'login.validation.email': 'ትክክለኛ ኢሜይል ያስገቡ።',
      'login.validation.password': 'የይለፍ ቃልዎን ያስገቡ።',
      'login.session_expired': 'ክፍለ ጊዜዎ አብቅቷል። እባክዎ እንደገና ይግቡ።',

      // ── Register ─────────────────────────────────────────────────────
      'register.heading': 'መለያ ይፍጠሩ',
      'register.subheading': 'እንደ ቆምቦልቻ ዜጋ ይመዝገቡ። የሰብሳቢ ሒሳቦች በአስተዳዳሪ ይፈጠራሉ።',
      'register.first_name': 'ስም',
      'register.first_name_placeholder': 'ዓበበ',
      'register.last_name': 'የአባት ስም',
      'register.last_name_placeholder': 'ቀበደ',
      'register.email': 'ኢሜይል አድራሻ',
      'register.phone': 'ስልክ ቁጥር',
      'register.phone_hint': 'ኢትዮጵያ፦ +251 ወይም 09XX',
      'register.phone_placeholder': '+251 9XX XXX XXX',
      'register.phone_format': 'ቅርጸት፦ +251911234567 ወይም 0911234567',
      'register.zone': 'ዞን / አካባቢ',
      'register.zone_loading': 'ዞኖች በመጫን ላይ…',
      'register.zone_select': 'ዞንዎን ይምረጡ',
      'register.zone_unavailable': 'ዞኖች አይገኙም። ዳግም ሞክር።',
      'register.password': 'የሚስጥር ቁጥር',
      'register.password_placeholder': 'ቢያንስ 8 ቁምፊ፣ ፊደልና ቁጥር ያካትቱ',
      'register.confirm_password': 'የሚስጥር ቁጥር ያረጋግጡ',
      'register.confirm_placeholder': 'የሚስጥር ቁጥርዎን ደግሙ',
      'register.terms': 'የ{terms} እና {privacy}ን ተቀብያለሁ',
      'register.terms_link': 'አገልግሎት ውሎችን',
      'register.privacy_link': 'የግለ ሕይወት ፖሊሲ',
      'register.submit': 'መለያ ፍጠር',
      'register.creating': 'ሒሳብ በመፍጠር ላይ…',
      'register.have_account': 'ቀደም ሲል መለያ አለዎት?',
      'register.sign_in_link': 'ይግቡ',
      'register.pw_weak': 'ደካማ',
      'register.pw_fair': 'መካከለኛ',
      'register.pw_good': 'ጥሩ',
      'register.pw_strong': 'ጠንካራ',
      'register.err.first_name': 'ስም ያስፈልጋል።',
      'register.err.last_name': 'የአባት ስም ያስፈልጋል።',
      'register.err.email': 'ኢሜይል ያስፈልጋል።',
      'register.err.zone': 'ዞንዎን ይምረጡ።',
      'register.err.phone': 'ትክክለኛ የኢትዮጵያ ስልክ ቁጥር ያስገቡ (ለምሳሌ +251911234567)።',
      'register.err.password_length': 'የሚስጥር ቁጥር ቢያንስ 8 ቁምፊ መሆን አለበት።',
      'register.err.password_chars': 'የሚስጥር ቁጥር ፊደልና ቁጥር ማካተት አለበት።',
      'register.err.confirm': 'የሚስጥር ቁጥሮቹ አይዛመዱም።',
      'register.err.terms': 'ውሎቹን መቀበል አለቦት።',
      'register.pending_success': 'ምዝገባዎ ተቀብሏል። መለያዎ የአስተዳዳሪ ፈቃድ እየጠበቀ ነው። ከተፈቀደ በኋላ መግባት ይችላሉ።',
      'register.failed': 'ምዝገባ አልተሳካም። እባክዎ እንደገና ይሞክሩ።',

      // ── Reset password ───────────────────────────────────────────────
      'reset.heading': 'የሚስጥር ቁጥርዎን ዳግምስ',
      'reset.subheading': 'ከዚህ በታች አዲስ የሚስጥር ቁጥርዎን ያስገቡ።',
      'reset.new_password': 'አዲስ የሚስጥር ቁጥር',
      'reset.confirm_password': 'አዲስ የሚስጥር ቁጥር ያረጋግጡ',
      'reset.submit': 'የሚስጥር ቁጥር ዳግምስ',
      'reset.submitting': 'ዳግምስ በመደረግ ላይ…',
      'reset.success': 'የሚስጥር ቁጥር ተዳግምስቷል። አሁን ሊገቡ ይችላሉ።',
      'reset.link_expired': 'ይህ ማስፈጸሚያ ሊንክ ጊዜው አልፎ ወይም ልክ አይደለም።',

      // ── Citizen dashboard ────────────────────────────────────────────
      'citizen.welcome': 'እንኳን ደህና መጡ',
      'citizen.sidebar.home': 'መነሻ',
      'citizen.sidebar.report': 'ችግር ሪፖርት አድርግ',
      'citizen.sidebar.my_reports': 'ሪፖርቶቼ',
      'citizen.sidebar.nearby': 'አቅራቢያ ኮንቴነሮች',
      'citizen.sidebar.schedule': 'የስርዓት ሰሌዳ',
      'citizen.sidebar.profile': 'መለያዬ',
      'citizen.sidebar.tips': 'የሥነ ምህዳር ምክሮች',
      'citizen.next_pickup': 'ቀጣይ ስብሰባ',
      'citizen.no_pickup': 'ቀጣይ ስብሰባ የለም።',
      'citizen.nearby_bins': 'አቅራቢያ ኮንቴነሮች',
      'citizen.my_reports': 'ሪፖርቶቼ',
      'citizen.report_issue': 'ችግር ሪፖርት አድርግ',
      'citizen.report_type': 'የችግር ዓይነት',
      'citizen.report_location': 'ቦታ መግለጫ',
      'citizen.report_description': 'ዝርዝር',
      'citizen.report_priority': 'ቅድሚያ',
      'report.filter.all_priorities': 'ሁሉም ቅድሚያዎች',
      'report.filter.from': 'ከቀን',
      'report.filter.to': 'እስከ ቀን',
      'report.priority.low': 'ዝቅተኛ',
      'report.priority.medium': 'መካከለኛ',
      'report.priority.high': 'ከፍተኛ',
      'citizen.report_submit': 'ሪፖርት ላክ',
      'citizen.report_submitting': 'በመላክ ላይ…',

      // ── Collector dashboard ──────────────────────────────────────────
      'collector.sidebar.route': 'የዛሬ መንገድ',
      'collector.sidebar.tasks': 'ተግባር ዝርዝር',
      'collector.sidebar.deliveries': 'ቆሻሻ ማድረሻ',
      'collector.sidebar.reports': 'የተሰጡ ሪፖርቶች',
      'collector.sidebar.notifications': 'ማስጠንቀቂያዎች',
      'collector.sidebar.history': 'ታሪክ',
      'collector.sidebar.offline': 'ኦፍላይን ሰልፍ',
      'collector.sidebar.profile': 'መለያዬ',
      'collector.stat.assigned': 'የተሰጡ ኮንቴነሮች',
      'collector.route.select': 'መንገድ ይምረጡ',
      'collector.route.choose': 'መንገድ ይምረጡ',
      'collector.route.none': 'መንገድ የለም',
      'collector.stat.collected': 'ዛሬ የተሰበሰቡ',
      'collector.stat.remaining': 'የቀሩ',
      'collector.stat.distance': 'የመንገድ ርቀት',
      'collector.route_map': 'የመንገድ ካርታ',
      'collector.route_info': 'የመንገድ መረጃ',
      'collector.checklist': 'የኮንቴነር ስብሰባ ዝርዝር',
      'collector.collect_btn': 'ሰብስብ',
      'collector.tasks.none': 'የተመደበ የስብስብ ተግባር የለም።',
      'collector.tasks.cached': 'ከአካባቢያዊ ማህደር የተቀመጡ ተግባሮች እየታዩ ነው',
      'collector.modal.title': 'ስብሰባ ይመዝግቡ',
      'collector.modal.bin': 'ኮንቴነር',
      'collector.modal.waste_type': 'የቆሻሻ ዓይነት',
      'collector.modal.weight': 'የቆሻሻ ክብደት (ኪ.ግ.)',
      'collector.modal.notes': 'ማስታወሻ',
      'collector.modal.confirm': 'እንደተሰበሰበ ምልክት አድርግ',
      'collector.modal.offline_info': 'ኦፍላይን ነዎት። ስብሰባ በቦታ ተቀምጦ ሲኦንላይን ሲሆኑ ይላካል።',
      'collector.history': 'የስብሰባ ታሪክ',
      'collector.offline_queue': 'ኦፍላይን ሰልፍ',
      'collector.sync_now': 'አሁን አስተባብር',
      'collector.offline.empty': 'የሚላክ ስብስብ የለም። ሁሉም ተመሳስሏል።',
      'collector.offline.description': 'ከመስመር ውጭ የተመዘገቡ ስብስቦች እዚህ ይታያሉ። ግንኙነት ሲመለስ በራስ-ሰር ይላካሉ።',
      'collector.offline.recorded_at': 'የተመዘገበበት ጊዜ',
      'collector.offline.bin': 'ኮንቴነር',
      'collector.offline.waste_type': 'የቆሻሻ ዓይነት',
      'collector.offline.weight': 'ክብደት',
      'collector.offline.status': 'ሁኔታ',
      'collector.offline.status.pending': 'በመጠባበቅ ላይ',
      'collector.offline.status.synced': 'ተመሳስሏል',
      'collector.offline.status.conflict': 'ግጭት',
      'collector.offline.status.failed': 'አልተሳካም',
      'collector.offline.message': 'መልዕክት',
      'collector.offline.retry': 'እንደገና ሞክር',
      'collector.offline.remove': 'ከአካባቢያዊ ዝርዝር አስወግድ',
      'collector.offline.removed': 'መዝገቡ ከአካባቢያዊ ዝርዝር ተወግዷል።',
      'collector.offline.retry_ready': 'መዝገቡ እንደገና ለመላክ ተዘጋጅቷል።',
      'collector.offline.retry_error': 'መዝገቡን እንደገና መላክ አልተቻለም።',
      'collector.offline.sync_empty': 'የሚላክ መዝገብ የለም።',
      'collector.offline.try_sync': 'ለማመሳሰል ሞክር',
      'collector.offline.banner': 'ከመስመር ውጭ ነዎት። ተግባሮች ከአካባቢያዊ ማህደር ይታያሉ። ስብስቦች ተቀምጠው ግንኙነት ሲመለስ ይላካሉ።',
      'offline.label': 'ከመስመር ውጭ ነዎት።',
      'collector.offline.sync_complete': 'ማመሳሰል ተጠናቋል፦ {summary}።',
      'collector.offline.synced_count': '{count} መዝገብ ተልኳል',
      'collector.offline.conflict_count': '{count} ግጭት(ዎች) — በሌላ መሣሪያ ላይ አስቀድሞ ተሰብስቧል',
      'collector.offline.failed_count': '{count} በቋሚነት ውድቅ ተደርጓል',
      'collector.reports.view_photo': 'ፎቶውን ይመልከቱ',
      'collector.reports.hide_photo': 'ፎቶውን ደብቅ',
      'collector.reports.photo_alt': 'ከሪፖርት {ref} ጋር የተያያዘ ፎቶ',
      'collector.delivery.capacity_title': 'ከአቅም በላይ ማድረስን ያረጋግጡ',
      'collector.delivery.capacity_warning': 'ይህ ማድረሻ ማዕከሉን ከተዋቀረው አቅም በላይ ያደርሰዋል (አቅም {capacity} ኪ.ግ.፤ ከማድረሱ በኋላ {projected} ኪ.ግ.).',
      'collector.delivery.confirm_over': 'ከአቅም በላይ ማድረሻውን መዝግብ',
      'collector.delivery.discrepancy': 'ልዩነት {difference} ኪ.ግ.',
      'collector.on_duty': 'በሥራ ላይ',
      'collector.no_route': 'ንቁ መንገድ አልተሰጠዎትም። አስተዳዳሪዎን ያነጋግሩ።',

      // ── Admin dashboard ──────────────────────────────────────────────
      'admin.sidebar.overview': 'አጠቃላይ ዕይታ',
      'admin.sidebar.bins': 'ቆሻሻ ኮንቴነሮች',
      'admin.sidebar.collectors': 'ሰብሳቢዎች',
      'admin.sidebar.routes': 'መንገዶች',
      'admin.sidebar.tasks': 'የስብሰባ ተግባሮች',
      'admin.sidebar.vehicles': 'ተሽከርካሪዎች',
      'admin.sidebar.reports': 'ሪፖርቶች',
      'admin.sidebar.disposal': 'ቆሻሻ ማጥፊያ ማዕከሎች',
      'admin.sidebar.schedule': 'የሰሌዳ ሰሌዳ',
      'admin.sidebar.zones': 'ዞኖች',
      'admin.sidebar.citizens': 'ዜጎች',
      'admin.sidebar.analytics': 'ትንታኔ',
      'admin.sidebar.recycling': 'ዑደት',
      'admin.sidebar.settings': 'ቅንብሮች',
      'admin.sidebar.notifications': 'ማስጠንቀቂያዎች',
      'admin.citizen.approved': 'የዜጋው መለያ ጸድቋል።',
      'admin.citizen.email_queued': 'የማጽደቂያ ኢሜይሉ ለመላክ ተሰልፏል፤ መድረሱ ገና አልተረጋገጠም።',
      'admin.citizen.email_not_configured': 'የኢሜይል ማድረሻ አልተዋቀረም፤ የማጽደቂያ ኢሜይል አልተላከም።',
      'admin.citizen.email_sent': 'የማጽደቂያ ኢሜይሉ ተልኳል።',
      'admin.citizen.email_failed': 'ማጽደቁ ተቀምጧል፣ ግን የማጽደቂያ ኢሜይሉን ወደ መላኪያ ወረፋ ማስገባት አልተቻለም።',
      'admin.citizen.email_unknown': 'ማጽደቁ ተቀምጧል፣ ግን የኢሜይል ማድረሻ ሁኔታው አልታወቀም።',
      'admin.overdue.title': 'የሚዘገዩ የስብስብ ተግባሮች',
      'admin.overdue.limit': 'ከጠቅላላ {count} የዘገዩ ተግባሮች እስከ 100 እዚህ ይታያሉ።',

      // ── Waste types ──────────────────────────────────────────────────
      'waste.general': 'አጠቃላይ',
      'waste.recyclable': 'ሊቀነስ የሚችል',
      'waste.organic': 'ኦርጋኒክ',
      'waste.hazardous': 'አደገኛ',

      // ── Bin statuses ─────────────────────────────────────────────────
      'bin.status.active': 'ንቁ',
      'bin.status.full': 'ሞልቷል',
      'bin.status.damaged': 'ተበላሽቷል',
      'bin.status.inactive': 'ቆሟል',

      // ── Task statuses ────────────────────────────────────────────────
      'task.status.pending': 'በጥበቃ ላይ',
      'task.status.assigned': 'ተሰጥቷል',
      'task.status.in_progress': 'በሂደት ላይ',
      'task.status.completed': 'ተጠናቋል',
      'task.status.missed': 'ተዘለለ',
      'task.status.cancelled': 'ተሰርዟል',
      'account.status.active': 'ንቁ',
      'account.status.inactive': 'ቦዝኗል',
      'account.status.suspended': 'ታግዷል',
      'account.status.pending': 'በጥበቃ ላይ',
      'report.status.pending': 'በጥበቃ ላይ',
      'report.status.in_progress': 'በሂደት ላይ',
      'report.status.resolved': 'ተፈትቷል',
      'report.status.rejected': 'ውድቅ ተደርጓል',
      'report.submit.select_type': 'እባክዎ የችግሩን ዓይነት ይምረጡ።',
      'report.submit.location': 'ቦታውን ያስገቡ።',
      'report.submit.description': 'ዝርዝር መግለጫ ያስገቡ።',
      'report.submit.photo_type': 'JPEG፣ PNG ወይም WebP ምስል ብቻ ይፈቀዳል።',
      'report.submit.photo_size': 'የፎቶው መጠን ከ5 MB በታች መሆን አለበት።',
      'report.submit.submitting': 'በመላክ ላይ…',
      'report.submit.failed': 'ሪፖርቱን መላክ አልተሳካም። እባክዎ እንደገና ይሞክሩ።',
      'report.submit.success': 'ሪፖርቱ ተልኳል። ማጣቀሻ፦ {ref}። በሪፖርቶቼ ስር ሁኔታውን ይከታተሉ።',
      'report.photo.view': 'ፎቶግራፉን ይመልከቱ',
      'report.photo.hide': 'ፎቶግራፉን ደብቅ',
      'report.photo.title': 'የግል ሪፖርት ፎቶግራፍ',
      'report.photo.alt': 'ከሪፖርት {ref} ጋር የተያያዘ ፎቶግራፍ',
      'report.photo.loading': 'የግል ፎቶግራፉ በመጫን ላይ…',
      'report.photo.unavailable': 'ፎቶግራፉ አይገኝም ወይም የመመልከት ፈቃድ የለም።',
      'report.action.view': 'ይመልከቱ',
      'report.action.assigned': 'ተመድቧል',
      'citizen.timeline.review': 'በግምገማ ላይ',
      'citizen.timeline.assigned': 'ለሰብሳቢ ተመድቧል',

      // ── Report issue types ───────────────────────────────────────────
      'report.type.overflowing_bin': 'ሞልቶ ፈሷል',
      'report.type.missed_pickup': 'ያልተሰበሰበ',
      'report.type.illegal_dumping': 'ህገ ወጥ ቆሻሻ',
      'report.type.damaged_bin': 'ተበላሽ ኮንቴነር',
      'report.type.bad_odor': 'ደስ ያላለ ሽታ',
      'report.type.other': 'ሌላ',

      // ── Days of week ─────────────────────────────────────────────────
      'day.monday': 'ሰኞ',
      'day.tuesday': 'ማክሰኞ',
      'day.wednesday': 'ረቡዕ',
      'day.thursday': 'ሐሙስ',
      'day.friday': 'አርብ',
      'day.saturday': 'ቅዳሜ',
      'day.sunday': 'እሁድ',

      // ── Notifications ────────────────────────────────────────────────
      'notifications.mark_all_read': 'ሁሉም ያነበቡ ምልክት ያድርጉ',
      'notifications.none': 'ምንም ማስጠንቀቂያ የለም።',
      'notifications.unread': 'ያልተነበቡ',

      // ── Application update banner ───────────────────────────────────
      'update.banner_message': 'አዲስ የስማርትዌስት ቅጽ ይገኛል። ከማዘመኑ በፊት ሥራዎን ያስቀምጡ።',
      'update.now': 'አሁን አዘምን',
      'update.updating': 'በማዘመን ላይ…',
      'update.later': 'ቆይተው',

      // ── Pagination controls ─────────────────────────────────────────
      'pagination.aria': 'የገጽ አሰልፍ',
      'pagination.previous': 'ቀዳሚ',
      'pagination.next': 'ቀጣይ',
      'pagination.page_info': 'ገጽ {page} ከ {last}',
    },
  };

  // Literal copy still emitted by older dashboard renderers. Keep these in one
  // map so dynamically rendered tables, empty states, modal labels, and toasts
  // can be localized without rewriting every renderer at once.
  const dynamicAmharic = {
    'Loading notifications…': 'ማስታወቂያዎች በመጫን ላይ…', 'No notifications yet.': 'እስካሁን ማስታወቂያ የለም።',
    'Loading…': 'በመጫን ላይ…', 'No recent activity.': 'የቅርብ ጊዜ እንቅስቃሴ የለም።',
    'Activity unavailable.': 'እንቅስቃሴው አልተገኘም።', 'No bins found.': 'ኮንቴነር አልተገኘም።',
    'No collectors found.': 'ሰብሳቢ አልተገኘም።', 'No reports found.': 'ሪፖርት አልተገኘም።',
    'No routes found.': 'መንገድ አልተገኘም።', 'No readings recorded.': 'ምንም ንባብ አልተመዘገበም።',
    'Unable to load delivery records.': 'የማድረሻ መዝገቦችን መጫን አልተቻለም።',
    'Saving…': 'በማስቀመጥ ላይ…', 'Save Changes': 'ለውጦችን አስቀምጥ',
    'Bin updated successfully.': 'ኮንቴነሩ ተዘምኗል።', 'Zone, location, and waste type are required.': 'ዞን፣ ቦታ እና የቆሻሻ ዓይነት ያስፈልጋሉ።',
    'Bin added successfully.': 'ኮንቴነሩ ታክሏል።', 'All required fields must be filled.': 'ሁሉም አስፈላጊ መስኮች መሞላት አለባቸው።',
    'Collector account created.': 'የሰብሳቢው መለያ ተፈጥሯል።', 'Token copied.': 'ቶከኑ ተቀድቷል።',
    'Could not copy automatically – select the token and copy it manually.': 'በራስ-ሰር መቅዳት አልተቻለም፤ ቶከኑን መርጠው በእጅ ይቅዱ።',
    'Report resolved.': 'ሪፖርቱ ተፈትቷል።', 'Report rejected.': 'ሪፖርቱ ውድቅ ተደርጓል።',
    'No active collectors available.': 'ንቁ ሰብሳቢዎች የሉም።', 'Invalid selection.': 'የተመረጠው ልክ አይደለም።',
    'Report assigned successfully.': 'ሪፖርቱ በተሳካ ሁኔታ ተመድቧል።', 'Route updated.': 'መንገዱ ተዘምኗል።',
    'Route created.': 'መንገዱ ተፈጥሯል።', 'Route deleted.': 'መንገዱ ተሰርዟል።',
    'Task deleted.': 'ተግባሩ ተሰርዟል።', 'Collection task assigned.': 'የስብሰባ ተግባሩ ተመድቧል።',
    'Vehicle updated.': 'ተሽከርካሪው ተዘምኗል።', 'Vehicle deleted.': 'ተሽከርካሪው ተሰርዟል።',
    'Vehicle added.': 'ተሽከርካሪው ታክሏል።', 'Center status updated.': 'የማዕከሉ ሁኔታ ተዘምኗል።',
    'Center deleted.': 'ማዕከሉ ተሰርዟል።', 'Disposal center added.': 'የቆሻሻ ማስወገጃ ማዕከሉ ታክሏል።',
    'Zone updated.': 'ዞኑ ተዘምኗል።', 'Citizen account updated.': 'የዜጋው መለያ ተዘምኗል።',
    'Unable to update the citizen zone.': 'የዜጋውን ዞን ማዘመን አልተቻለም።',
    'Loading private photo…': 'የግል ፎቶው በመጫን ላይ…', 'Sensor history ·': 'የዳሳሽ ታሪክ ·',
    'No zone': 'ዞን የለም', 'Unassigned': 'አልተመደበም', 'Center': 'ማዕከል', 'Address': 'አድራሻ',
    'Capacity': 'አቅም', 'Actions': 'ድርጊቶች', 'Device / Bin': 'መሣሪያ / ኮንቴነር',
    'Last communication': 'የመጨረሻ ግንኙነት', 'Health': 'ጤና', 'Latest fill': 'የቅርብ ጊዜ ሙላት',
    'Readings (24h / 7d)': 'ንባቦች (24 ሰዓት / 7 ቀን)', 'History': 'ታሪክ', 'Received': 'የተቀበለበት',
    'Reported': 'የተዘገበበት', 'Fill level': 'የሙላት ደረጃ', 'Reading ID': 'የንባብ መለያ',
    'Delivered': 'የተላከበት', 'Bin': 'ኮንቴነር', 'Collector': 'ሰብሳቢ', 'Notes': 'ማስታወሻዎች',
    'Code': 'ኮድ', 'Plate': 'ታርጋ', 'Type': 'ዓይነት', 'Route': 'መንገድ', 'Date': 'ቀን',
    'Time': 'ሰዓት', 'Status': 'ሁኔታ', 'Name': 'ስም', 'Email': 'ኢሜይል', 'Phone': 'ስልክ',
    'Zone': 'ዞን', 'Address': 'አድራሻ', 'Weight': 'ክብደት', 'Description': 'መግለጫ',
    'No route': 'መንገድ የለም', 'No bins on your assigned route.': 'በተመደበው መንገድ ላይ ኮንቴነር የለም።',
    'Task updated.': 'ተግባሩ ተዘምኗል።', 'Logging…': 'በመመዝገብ ላይ…',
    'Saved offline. Will sync when you reconnect.': 'ከመስመር ውጭ ተቀምጧል። እንደገና ሲገናኙ ይመሳሰላል።',
    'Could not save offline:': 'ከመስመር ውጭ ማስቀመጥ አልተቻለም፦',
    'Mark as Collected': 'እንደተሰበሰበ ምልክት አድርግ', 'Bin collected successfully!': 'ኮንቴነሩ በተሳካ ሁኔታ ተሰብስቧል!',
    'Connection lost. Saved offline for later sync.': 'ግንኙነቱ ተቋርጧል። በኋላ ለማመሳሰል ከመስመር ውጭ ተቀምጧል።',
    'Select an undelivered collection': 'ያልተላከ ስብስብ ይምረጡ', 'Select a disposal center': 'የማስወገጃ ማዕከል ይምረጡ',
    'No undelivered collections are available.': 'ያልተላከ ስብስብ የለም።',
    'No active disposal centers are configured. Contact your administrator.': 'ንቁ የማስወገጃ ማዕከል አልተዋቀረም። አስተዳዳሪዎን ያነጋግሩ።',
    'Waste delivery recorded.': 'የቆሻሻ ማድረሻው ተመዝግቧል።', 'No reports currently assigned to you.': 'በአሁኑ ጊዜ ምንም ሪፖርት አልተመደበልዎትም።',
    'No collection history yet.': 'እስካሁን የስብስብ ታሪክ የለም።', 'Stats unavailable.': 'ስታቲስቲክስ አልተገኘም።',
    'Your browser does not support location search.': 'አሳሽዎ የቦታ ፍለጋን አይደግፍም።',
    'Requesting location permission…': 'የቦታ ፈቃድ በመጠየቅ ላይ…',
    'Location was unavailable or permission was denied. Showing bins in your zone.': 'ቦታው አልተገኘም ወይም ፈቃድ ተከልክሏል። በዞንዎ ያሉ ኮንቴነሮችን እያሳየ ነው።',
    'No pickup scheduled': 'ምንም የቆሻሻ ማንሻ አልተያዘም', 'No bins found': 'ኮንቴነር አልተገኘም',
    'No specific bin': 'የተወሰነ ኮንቴነር የለም', 'Schedule unavailable': 'የጊዜ ሰሌዳው አልተገኘም',
    'No pickup schedule is currently available for your zone.': 'ለዞንዎ በአሁኑ ጊዜ የቆሻሻ ማንሻ መርሃ ግብር የለም።',
    'Loading schedule…': 'የጊዜ ሰሌዳው በመጫን ላይ…', 'Loading pickup schedule…': 'የቆሻሻ ማንሻ መርሃ ግብር በመጫን ላይ…',
    'Unable to load bins. You can still submit without selecting one.': 'ኮንቴነሮችን መጫን አልተቻለም። ምንም ሳይመርጡ ማቅረብ ይችላሉ።',
    'Resident': 'ነዋሪ', 'Destination': 'መድረሻ',
  };

  // ── State ────────────────────────────────────────────────────────────────
  let currentLocale = DEFAULT;
  const originalDynamicText = new WeakMap();
  let dynamicObserver = null;
  let reverseTranslationMap = null;

  function translateKnownText(root = document.body) {
    if (!reverseTranslationMap) {
      reverseTranslationMap = new Map();
      Object.keys(translations.en).forEach(key => {
        const source = translations.en[key];
        const translated = translations.am[key];
        if (source && translated && !/[{}]/.test(source)) reverseTranslationMap.set(source.trim(), translated);
      });
      Object.entries(dynamicAmharic).forEach(([source, translated]) => reverseTranslationMap.set(source, translated));
    }
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    let textNode;
    while ((textNode = walker.nextNode())) {
      const parent = textNode.parentElement;
      if (!parent || parent.closest('[data-i18n],script,style,textarea,input,select,option,[contenteditable="true"]')) continue;
      const value = textNode.nodeValue || '';
      const trimmed = value.trim();
      if (currentLocale === 'am') {
        const translated = reverseTranslationMap.get(trimmed);
        if (translated && translated !== trimmed) {
          if (!originalDynamicText.has(textNode)) originalDynamicText.set(textNode, value);
          textNode.nodeValue = value.replace(trimmed, translated);
        }
      } else if (originalDynamicText.has(textNode)) {
        textNode.nodeValue = originalDynamicText.get(textNode);
        originalDynamicText.delete(textNode);
      }
    }
  }

  // ── Helpers ──────────────────────────────────────────────────────────────

  function resolve(key, vars) {
    const dict = translations[currentLocale] || translations[DEFAULT];
    let str = dict[key] ?? translations[DEFAULT][key] ?? key;
    if (vars) {
      Object.entries(vars).forEach(([k, v]) => {
        str = str.replace(new RegExp(`\\{${k}\\}`, 'g'), String(v));
      });
    }
    return str;
  }

  function applyToDom() {
    const isAmharic = currentLocale === 'am';
    const html = document.documentElement;

    // Update <html lang>
    html.setAttribute('lang', isAmharic ? 'am' : 'en');

    // The Noto Serif Ethiopic font is loaded via CSS when this class is present.
    document.body.classList.toggle('lang-am', isAmharic);

    // text content
    document.querySelectorAll('[data-i18n]').forEach(el => {
      const key = el.getAttribute('data-i18n');
      el.textContent = resolve(key);
    });

    // placeholder attribute
    document.querySelectorAll('[data-i18n-placeholder]').forEach(el => {
      el.placeholder = resolve(el.getAttribute('data-i18n-placeholder'));
    });

    // aria-label attribute
    document.querySelectorAll('[data-i18n-aria]').forEach(el => {
      el.setAttribute('aria-label', resolve(el.getAttribute('data-i18n-aria')));
    });

    // title attribute
    document.querySelectorAll('[data-i18n-title]').forEach(el => {
      el.setAttribute('title', resolve(el.getAttribute('data-i18n-title')));
    });

    // Translate matching literal text in server-rendered and dynamically-created UI too.
    // This covers common statuses, actions, labels, and notifications that older renderers
    // still emit without data-i18n attributes; user-entered form values are never touched.
    translateKnownText();

    // Update the toggle button label
    const btn = document.getElementById('langToggleBtn');
    if (btn) {
      const span = btn.querySelector('[data-i18n="lang.toggle"]');
      if (span) { span.textContent = resolve('lang.toggle'); }
      const cur = btn.querySelector('[data-i18n="lang.current"]');
      if (cur) { cur.textContent = resolve('lang.current'); }
    }
  }

  // ── Font loading ─────────────────────────────────────────────────────────
  // Noto Serif Ethiopic is served from Google Fonts.
  // We lazy-load it only when Amharic is first selected.
  let ethiopicFontLoaded = false;
  function ensureEthiopicFont() {
    if (ethiopicFontLoaded) { return; }
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = 'https://fonts.googleapis.com/css2?family=Noto+Serif+Ethiopic:wght@400;600;700&display=swap';
    document.head.appendChild(link);
    ethiopicFontLoaded = true;
  }

  // ── Language toggle button ────────────────────────────────────────────────
  function injectToggleButton() {
    // Build the button once per page load.
    const btn = document.createElement('button');
    btn.id = 'langToggleBtn';
    btn.className = 'btn btn-sm btn-outline-success lang-toggle';
    btn.setAttribute('aria-label', 'Switch language / ቋንቋ ቀይር');
    btn.innerHTML = `<span class="lang-code fw-bold" data-i18n="lang.current">${resolve('lang.current')}</span>
      <span class="lang-name ms-1" data-i18n="lang.toggle">${resolve('lang.toggle')}</span>`;
    btn.addEventListener('click', () => {
      setLocale(currentLocale === 'en' ? 'am' : 'en');
    });

    // Inject into the page — try common placements in priority order.
    const placements = [
      // Dashboard top-bar: right-side flex container
      () => document.querySelector('.top-navbar .d-flex:last-child'),
      // Landing navbar: the ul.navbar-nav list
      () => {
        const ul = document.querySelector('.navbar-nav');
        if (!ul) { return null; }
        const li = document.createElement('li');
        li.className = 'nav-item ms-1';
        li.appendChild(btn);
        ul.appendChild(li);
        return true;   // signal that we inserted directly
      },
      // Auth pages: below the auth-card logo
      () => document.querySelector('.auth-card .text-center'),
    ];

    for (const place of placements) {
      const target = place();
      if (target === true) { return; }  // already inserted in the ul case
      if (target) { target.appendChild(btn); return; }
    }
  }

  // ── Public API ────────────────────────────────────────────────────────────

  /**
   * Look up a translation key with optional variable substitution.
   * Falls back to English then to the key itself.
   *
   * @param {string} key
   * @param {object} [vars]  e.g. { secs: 30 }
   * @returns {string}
   */
  function t(key, vars) {
    return resolve(key, vars);
  }

  /**
   * Change the active locale, persist the preference, and re-apply translations.
   *
   * @param {'en'|'am'} locale
   */
  function setLocale(locale) {
    if (!LOCALES.includes(locale)) { return; }
    currentLocale = locale;
    localStorage.setItem(STORAGE_KEY, locale);
    if (locale === 'am') { ensureEthiopicFont(); }
    applyToDom();
    // Dispatch an event so other scripts can react (e.g. re-render dynamic content).
    window.dispatchEvent(new CustomEvent('swk:locale-changed', { detail: { locale } }));
  }

  /**
   * Return the currently active locale code.
   *
   * @returns {'en'|'am'}
   */
  function getLocale() {
    return currentLocale;
  }

  /**
   * Initialise: read persisted preference, inject the toggle button, apply translations.
   * Call this once after DOMContentLoaded (or at the bottom of <body>).
   */
  function init() {
    const saved = localStorage.getItem(STORAGE_KEY);
    if (saved && LOCALES.includes(saved)) {
      currentLocale = saved;
    }
    if (currentLocale === 'am') { ensureEthiopicFont(); }
    injectToggleButton();
    applyToDom();
    if (!dynamicObserver && document.body) {
      dynamicObserver = new MutationObserver(records => {
        if (currentLocale !== 'am') return;
        for (const record of records) record.addedNodes.forEach(node => {
          if (node.nodeType === Node.TEXT_NODE) translateKnownText(node.parentElement || document.body);
          else if (node.nodeType === Node.ELEMENT_NODE) translateKnownText(node);
        });
      });
      dynamicObserver.observe(document.body, { childList: true, subtree: true });
    }
  }

  return { t, setLocale, getLocale, init };
})();

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../services/api_client.dart';
import '../theme/dis_theme.dart';
import '../widgets/business_card.dart';

class AccountScreen extends StatefulWidget {
  final DisApiClient api;
  final List<Map<String, dynamic>> categories;
  final bool isUr;
  final VoidCallback onAuthChanged;

  const AccountScreen({
    super.key,
    required this.api,
    required this.categories,
    required this.isUr,
    required this.onAuthChanged,
  });

  @override
  State<AccountScreen> createState() => _AccountScreenState();
}

class _AccountScreenState extends State<AccountScreen> {
  bool _isRegister = false;
  bool _loading = false;
  Map<String, dynamic>? _profile;

  final _nameCtrl = TextEditingController();
  final _emailCtrl = TextEditingController();
  final _passCtrl = TextEditingController();
  final _areaCtrl = TextEditingController();

  @override
  void initState() {
    super.initState();
    if (widget.api.isLoggedIn) _loadProfile();
  }

  @override
  void dispose() {
    _nameCtrl.dispose();
    _emailCtrl.dispose();
    _passCtrl.dispose();
    _areaCtrl.dispose();
    super.dispose();
  }

  Future<void> _persistToken(String? token) async {
    final prefs = await SharedPreferences.getInstance();
    if (token == null || token.isEmpty) {
      await prefs.remove('dis_bearer_token');
    } else {
      await prefs.setString('dis_bearer_token', token);
    }
    widget.onAuthChanged();
  }

  Future<void> _loadProfile() async {
    setState(() => _loading = true);
    try {
      final data = await widget.api.me();
      if (!mounted) return;
      setState(() {
        _profile = data;
        _loading = false;
      });
    } catch (e) {
      if (e is ApiException && e.statusCode == 401) {
        widget.api.bearerToken = null;
        await _persistToken(null);
      }
      if (!mounted) return;
      setState(() {
        _profile = null;
        _loading = false;
      });
    }
  }

  Future<void> _submitAuth() async {
    setState(() => _loading = true);
    try {
      if (_isRegister) {
        await widget.api.register(
          name: _nameCtrl.text.trim(),
          email: _emailCtrl.text.trim(),
          password: _passCtrl.text,
          area: _areaCtrl.text.trim(),
        );
      } else {
        await widget.api.login(_emailCtrl.text.trim(), _passCtrl.text);
      }
      await _persistToken(widget.api.bearerToken);
      await _loadProfile();
    } catch (e) {
      if (!mounted) return;
      setState(() => _loading = false);
      _snack(e.toString());
    }
  }

  Future<void> _logout() async {
    setState(() => _loading = true);
    await widget.api.logout();
    await _persistToken(null);
    if (!mounted) return;
    setState(() {
      _profile = null;
      _loading = false;
    });
  }

  Future<void> _deleteAccount(bool ur) async {
    final password = await showDialog<String>(
      context: context,
      builder: (_) => _DeleteAccountDialog(isUr: ur),
    );
    if (password == null || !mounted) return;
    setState(() => _loading = true);
    try {
      await widget.api.deleteAccount(password);
      await _persistToken(null);
      if (!mounted) return;
      setState(() {
        _profile = null;
        _loading = false;
      });
      _snack(ur
          ? 'آپ کا اکاؤنٹ اور اس کا ڈیٹا حذف کر دیا گیا ہے۔'
          : 'Your account and its data have been deleted.');
    } catch (e) {
      if (!mounted) return;
      setState(() => _loading = false);
      _snack(e.toString());
    }
  }

  void _snack(String msg) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    return Scaffold(
      appBar: AppBar(
        title: Text(
          ur ? 'میرا اکاؤنٹ' : 'My Account',
          style: const TextStyle(fontWeight: FontWeight.w800),
        ),
        actions: [
          if (widget.api.isLoggedIn)
            IconButton(
              tooltip: ur ? 'لاگ آؤٹ' : 'Log out',
              onPressed: _loading ? null : _logout,
              icon: const Icon(Icons.logout_rounded),
            ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : widget.api.isLoggedIn && _profile != null
              ? _buildDashboard(context, ur)
              : _buildAuthForm(context, ur),
    );
  }

  Widget _buildAuthForm(BuildContext context, bool ur) {
    final theme = Theme.of(context);
    return ListView(
      padding: const EdgeInsets.all(20),
      children: [
        const SizedBox(height: 8),
        Text(
          _isRegister
              ? (ur ? 'نیا اکاؤنٹ بنائیں' : 'Create an account')
              : (ur ? 'اپنا ڈیرہ میں لاگ ان کریں' : 'Sign in to Apna Dera'),
          style: theme.textTheme.headlineSmall?.copyWith(
            fontWeight: FontWeight.w800,
          ),
        ),
        const SizedBox(height: 6),
        Text(
          ur
              ? 'کاروبار شامل کریں، خون عطیہ دہندہ بنیں، ملازمت یا اعلان پوسٹ کریں۔'
              : 'Submit businesses, manage your donor profile, or post jobs & notices.',
          style: theme.textTheme.bodyMedium?.copyWith(
            color: theme.colorScheme.onSurfaceVariant,
          ),
        ),
        const SizedBox(height: 20),
        if (_isRegister) ...[
          TextField(
            controller: _nameCtrl,
            decoration: InputDecoration(labelText: ur ? 'پورا نام' : 'Full Name'),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _areaCtrl,
            decoration: InputDecoration(
              labelText: ur ? 'علاقہ (مثلاً صدر)' : 'Area (e.g. Saddar)',
            ),
          ),
          const SizedBox(height: 12),
        ],
        TextField(
          controller: _emailCtrl,
          keyboardType: TextInputType.emailAddress,
          decoration: InputDecoration(labelText: ur ? 'ای میل' : 'Email'),
        ),
        const SizedBox(height: 12),
        TextField(
          controller: _passCtrl,
          obscureText: true,
          decoration: InputDecoration(
            labelText: ur ? 'پاس ورڈ (کم از کم 8 حروف)' : 'Password (min 8 chars)',
          ),
        ),
        const SizedBox(height: 20),
        FilledButton(
          onPressed: _submitAuth,
          style: FilledButton.styleFrom(
            minimumSize: const Size.fromHeight(48),
            backgroundColor: DisColors.slate900,
            foregroundColor: Colors.white,
          ),
          child: Text(
            _isRegister
                ? (ur ? 'اکاؤنٹ بنائیں' : 'Create Account')
                : (ur ? 'لاگ ان' : 'Sign In'),
          ),
        ),
        const SizedBox(height: 12),
        TextButton(
          onPressed: () => setState(() => _isRegister = !_isRegister),
          child: Text(
            _isRegister
                ? (ur ? 'پہلے سے اکاؤنٹ ہے؟ لاگ ان کریں' : 'Already have an account? Sign in')
                : (ur ? 'نیا اکاؤنٹ بنائیں' : 'Need an account? Register'),
          ),
        ),
        TextButton(
          onPressed: () => DisLauncher.privacyPolicy(ur),
          child: Text(ur ? 'رازداری کی پالیسی' : 'Privacy policy'),
        ),
      ],
    );
  }

  Widget _buildDashboard(BuildContext context, bool ur) {
    final theme = Theme.of(context);
    final user = Map<String, dynamic>.from(_profile!['user'] as Map);
    final donor = _profile!['donor'] is Map
        ? Map<String, dynamic>.from(_profile!['donor'] as Map)
        : null;
    final listings = (_profile!['listings'] as List? ?? [])
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();

    return RefreshIndicator(
      onRefresh: _loadProfile,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Card(
            child: ListTile(
              leading: CircleAvatar(
                backgroundColor: DisColors.slate900,
                foregroundColor: Colors.white,
                child: Text(
                  (user['name']?.toString() ?? 'U').substring(0, 1).toUpperCase(),
                  style: const TextStyle(fontWeight: FontWeight.w800),
                ),
              ),
              title: Text(
                user['name']?.toString() ?? '',
                style: const TextStyle(fontWeight: FontWeight.w800),
              ),
              subtitle: Text('${user['email']} • ${user['area']}'),
            ),
          ),
          const SizedBox(height: 16),
          Text(
            ur ? 'شامل کریں' : 'Contribute',
            style: theme.textTheme.titleMedium?.copyWith(
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 8),
          Card(
            child: Column(
              children: [
                ListTile(
                  leading: const Icon(Icons.add_business_rounded, color: DisColors.brand),
                  title: Text(ur ? 'نیا کاروبار شامل کریں' : 'Submit a Business'),
                  subtitle: Text(ur ? 'تصویری ثبوت کے ساتھ' : 'With camera or gallery proof photo'),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () => _openSubmitBusiness(ur),
                ),
                const Divider(height: 1),
                ListTile(
                  leading: const Icon(Icons.water_drop_rounded, color: DisColors.danger),
                  title: Text(ur ? 'خون عطیہ پروفائل' : 'Blood Donor Profile'),
                  subtitle: Text(
                    donor != null
                        ? '${donor['blood_group']} • ${donor['available'] == 1 ? (ur ? "دستیاب" : "Available") : (ur ? "غیر دستیاب" : "Paused")}'
                        : (ur ? 'بطور عطیہ دہندہ رجسٹر کریں' : 'Register as a blood donor'),
                  ),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () => _openDonorSheet(ur, donor, user['area']?.toString() ?? ''),
                ),
                const Divider(height: 1),
                ListTile(
                  leading: const Icon(Icons.work_outline_rounded, color: DisColors.blue),
                  title: Text(ur ? 'ملازمت پوسٹ کریں' : 'Post a Job'),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () => _openJobSheet(ur),
                ),
                const Divider(height: 1),
                ListTile(
                  leading: const Icon(Icons.campaign_outlined, color: DisColors.amber),
                  title: Text(ur ? 'اعلان پوسٹ کریں' : 'Post a Community Notice'),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () => _openNoticeSheet(ur),
                ),
              ],
            ),
          ),
          if (listings.isNotEmpty) ...[
            const SizedBox(height: 20),
            Text(
              ur ? 'میرے کاروبار' : 'My Businesses',
              style: theme.textTheme.titleMedium?.copyWith(
                fontWeight: FontWeight.w800,
              ),
            ),
            const SizedBox(height: 8),
            ...listings.map(
              (b) => Padding(
                padding: const EdgeInsets.only(bottom: 8),
                child: Card(
                  child: ListTile(
                    title: Text(
                      b['name']?.toString() ?? '',
                      style: const TextStyle(fontWeight: FontWeight.w700),
                    ),
                    subtitle: Text('${b['category_label']} • ${b['area'] ?? ''}'),
                    trailing: Chip(
                      label: Text(
                        b['status']?.toString() ?? 'pending',
                        style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700),
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ],
          const SizedBox(height: 20),
          TextButton(
            onPressed: () => DisLauncher.privacyPolicy(ur),
            child: Text(ur ? 'رازداری کی پالیسی' : 'Privacy policy'),
          ),
          TextButton(
            style: TextButton.styleFrom(foregroundColor: DisColors.danger),
            onPressed: () => _deleteAccount(ur),
            child: Text(ur ? 'میرا اکاؤنٹ حذف کریں' : 'Delete my account'),
          ),
        ],
      ),
    );
  }

  Future<void> _openSubmitBusiness(bool ur) async {
    final nameCtrl = TextEditingController();
    final areaCtrl = TextEditingController();
    final phoneCtrl = TextEditingController();
    final addressCtrl = TextEditingController();
    final hoursCtrl = TextEditingController();
    final descCtrl = TextEditingController();
    String selectedCat = widget.categories.isNotEmpty
        ? widget.categories.first['slug'].toString()
        : 'grocery';
    XFile? photo;
    bool busy = false;

    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModal) => Padding(
          padding: EdgeInsets.fromLTRB(
            20,
            4,
            20,
            MediaQuery.of(ctx).viewInsets.bottom + 24,
          ),
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  ur ? 'کاروبار شامل کریں' : 'Submit a Business',
                  style: Theme.of(ctx).textTheme.titleLarge?.copyWith(
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const SizedBox(height: 14),
                TextField(
                  controller: nameCtrl,
                  decoration: InputDecoration(labelText: ur ? 'کاروبار کا نام' : 'Business Name'),
                ),
                const SizedBox(height: 10),
                DropdownButtonFormField<String>(
                  initialValue: selectedCat,
                  decoration: InputDecoration(labelText: ur ? 'زمرہ' : 'Category'),
                  items: widget.categories
                      .map(
                        (c) => DropdownMenuItem(
                          value: c['slug'].toString(),
                          child: Text(
                            ur && (c['name_ur']?.toString().isNotEmpty ?? false)
                                ? c['name_ur'].toString()
                                : c['name_en'].toString(),
                          ),
                        ),
                      )
                      .toList(),
                  onChanged: (v) {
                    if (v != null) setModal(() => selectedCat = v);
                  },
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: areaCtrl,
                  decoration: InputDecoration(labelText: ur ? 'علاقہ' : 'Area'),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: phoneCtrl,
                  keyboardType: TextInputType.phone,
                  decoration: InputDecoration(labelText: ur ? 'فون نمبر' : 'Phone Number'),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: addressCtrl,
                  decoration: InputDecoration(labelText: ur ? 'پتہ (اختیاری)' : 'Address (optional)'),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: hoursCtrl,
                  decoration: InputDecoration(labelText: ur ? 'اوقات (اختیاری)' : 'Hours (optional)'),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: descCtrl,
                  decoration: InputDecoration(
                    labelText: ur ? 'تفصیل (اختیاری)' : 'Description (optional)',
                    hintText: ur
                        ? 'ڈاکٹر کے لیے شعبہ لکھیں: دل، جلد، بچے…'
                        : 'For a doctor, write the specialty: heart, skin, child…',
                  ),
                ),
                const SizedBox(height: 12),
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton.icon(
                        onPressed: () async {
                          final picked = await ImagePicker().pickImage(
                            source: ImageSource.camera,
                            maxWidth: 1600,
                            imageQuality: 80,
                          );
                          if (picked != null) setModal(() => photo = picked);
                        },
                        icon: const Icon(Icons.camera_alt_outlined, size: 18),
                        label: Text(ur ? 'کیمرہ' : 'Camera'),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: OutlinedButton.icon(
                        onPressed: () async {
                          final picked = await ImagePicker().pickImage(
                            source: ImageSource.gallery,
                            maxWidth: 1600,
                            imageQuality: 80,
                          );
                          if (picked != null) setModal(() => photo = picked);
                        },
                        icon: const Icon(Icons.photo_library_outlined, size: 18),
                        label: Text(ur ? 'گیلری' : 'Gallery'),
                      ),
                    ),
                  ],
                ),
                if (photo != null)
                  Padding(
                    padding: const EdgeInsets.only(top: 6),
                    child: Text(
                      '✓ ${photo!.name}',
                      style: const TextStyle(color: DisColors.brand, fontWeight: FontWeight.w600),
                    ),
                  ),
                const SizedBox(height: 16),
                FilledButton(
                  style: FilledButton.styleFrom(
                    minimumSize: const Size.fromHeight(46),
                    backgroundColor: DisColors.slate900,
                    foregroundColor: Colors.white,
                  ),
                  onPressed: busy
                      ? null
                      : () async {
                          if (photo == null) {
                            _snack(ur ? 'براہ کرم دکان کی تصویر منتخب کریں' : 'Please attach a proof photo');
                            return;
                          }
                          setModal(() => busy = true);
                          try {
                            await widget.api.submitBusiness(
                              name: nameCtrl.text.trim(),
                              category: selectedCat,
                              area: areaCtrl.text.trim(),
                              phone: phoneCtrl.text.trim(),
                              address: addressCtrl.text.trim(),
                              hours: hoursCtrl.text.trim(),
                              description: descCtrl.text.trim(),
                              proofImagePath: photo!.path,
                            );
                            if (ctx.mounted) Navigator.pop(ctx);
                            _snack(ur ? 'درخواست جمع ہو گئی (منظوری زیرِ غور)' : 'Submitted for review!');
                            _loadProfile();
                          } catch (e) {
                            setModal(() => busy = false);
                            _snack(e.toString());
                          }
                        },
                  child: Text(busy ? '...' : (ur ? 'جمع کروائیں' : 'Submit for Review')),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Future<void> _openDonorSheet(
    bool ur,
    Map<String, dynamic>? existing,
    String defaultArea,
  ) async {
    const groups = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
    String group = existing?['blood_group']?.toString() ?? 'O+';
    final areaCtrl = TextEditingController(
      text: existing?['area']?.toString() ?? defaultArea,
    );
    final phoneCtrl = TextEditingController(
      text: existing?['phone']?.toString() ?? '',
    );
    bool available = existing == null || existing['available'] == 1;
    bool busy = false;

    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModal) => Padding(
          padding: EdgeInsets.fromLTRB(
            20,
            4,
            20,
            MediaQuery.of(ctx).viewInsets.bottom + 24,
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                ur ? 'خون عطیہ پروفائل' : 'Blood Donor Profile',
                style: Theme.of(ctx).textTheme.titleLarge?.copyWith(
                  fontWeight: FontWeight.w800,
                ),
              ),
              const SizedBox(height: 14),
              DropdownButtonFormField<String>(
                initialValue: group,
                decoration: InputDecoration(labelText: ur ? 'بلڈ گروپ' : 'Blood Group'),
                items: groups
                    .map((g) => DropdownMenuItem(value: g, child: Text(g)))
                    .toList(),
                onChanged: (v) {
                  if (v != null) setModal(() => group = v);
                },
              ),
              const SizedBox(height: 10),
              TextField(
                controller: areaCtrl,
                decoration: InputDecoration(labelText: ur ? 'علاقہ' : 'Area'),
              ),
              const SizedBox(height: 10),
              TextField(
                controller: phoneCtrl,
                keyboardType: TextInputType.phone,
                decoration: InputDecoration(labelText: ur ? 'فون نمبر' : 'Phone Number'),
              ),
              SwitchListTile(
                contentPadding: EdgeInsets.zero,
                title: Text(ur ? 'خون عطیہ کے لیے دستیاب' : 'Available to donate'),
                value: available,
                onChanged: (v) => setModal(() => available = v),
              ),
              const SizedBox(height: 10),
              FilledButton(
                style: FilledButton.styleFrom(
                  minimumSize: const Size.fromHeight(46),
                  backgroundColor: DisColors.danger,
                  foregroundColor: Colors.white,
                ),
                onPressed: busy
                    ? null
                    : () async {
                        setModal(() => busy = true);
                        try {
                          await widget.api.saveDonor(
                            bloodGroup: group,
                            area: areaCtrl.text.trim(),
                            phone: phoneCtrl.text.trim(),
                            available: available,
                          );
                          if (ctx.mounted) Navigator.pop(ctx);
                          _snack(ur ? 'محفوظ ہو گیا' : 'Donor profile saved');
                          _loadProfile();
                        } catch (e) {
                          setModal(() => busy = false);
                          _snack(e.toString());
                        }
                      },
                child: Text(ur ? 'محفوظ کریں' : 'Save Donor Profile'),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Future<void> _openJobSheet(bool ur) async {
    final titleCtrl = TextEditingController();
    final empCtrl = TextEditingController();
    final areaCtrl = TextEditingController();
    final contactCtrl = TextEditingController();
    final descCtrl = TextEditingController();
    final defaultExp = DateTime.now().add(const Duration(days: 14));
    final expStr =
        '${defaultExp.year}-${defaultExp.month.toString().padLeft(2, '0')}-${defaultExp.day.toString().padLeft(2, '0')}';

    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (ctx) => Padding(
        padding: EdgeInsets.fromLTRB(
          20,
          4,
          20,
          MediaQuery.of(ctx).viewInsets.bottom + 24,
        ),
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                ur ? 'ملازمت پوسٹ کریں' : 'Post a Job',
                style: Theme.of(ctx).textTheme.titleLarge?.copyWith(
                  fontWeight: FontWeight.w800,
                ),
              ),
              const SizedBox(height: 12),
              TextField(controller: titleCtrl, decoration: InputDecoration(labelText: ur ? 'ملازمت کا عنوان' : 'Job Title')),
              const SizedBox(height: 10),
              TextField(controller: empCtrl, decoration: InputDecoration(labelText: ur ? 'ادارہ / دکان' : 'Employer / Shop')),
              const SizedBox(height: 10),
              TextField(controller: areaCtrl, decoration: InputDecoration(labelText: ur ? 'علاقہ' : 'Area')),
              const SizedBox(height: 10),
              TextField(controller: contactCtrl, decoration: InputDecoration(labelText: ur ? 'رابطہ نمبر' : 'Contact')),
              const SizedBox(height: 10),
              TextField(controller: descCtrl, maxLines: 3, decoration: InputDecoration(labelText: ur ? 'تفصیل (کم از کم 20 حروف)' : 'Description (min 20 chars)')),
              const SizedBox(height: 16),
              FilledButton(
                style: FilledButton.styleFrom(
                  minimumSize: const Size.fromHeight(46),
                  backgroundColor: DisColors.slate900,
                  foregroundColor: Colors.white,
                ),
                onPressed: () async {
                  try {
                    await widget.api.createJob(
                      title: titleCtrl.text.trim(),
                      employer: empCtrl.text.trim(),
                      area: areaCtrl.text.trim(),
                      contact: contactCtrl.text.trim(),
                      description: descCtrl.text.trim(),
                      expiresAt: expStr,
                    );
                    if (ctx.mounted) Navigator.pop(ctx);
                    _snack(ur ? 'ملازمت منظوری کے لیے جمع ہو گئی' : 'Job submitted for review!');
                  } catch (e) {
                    _snack(e.toString());
                  }
                },
                child: Text(ur ? 'جمع کروائیں' : 'Submit Job'),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Future<void> _openNoticeSheet(bool ur) async {
    final titleCtrl = TextEditingController();
    final bodyCtrl = TextEditingController();
    final defaultExp = DateTime.now().add(const Duration(days: 7));
    final expStr =
        '${defaultExp.year}-${defaultExp.month.toString().padLeft(2, '0')}-${defaultExp.day.toString().padLeft(2, '0')}';

    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (ctx) => Padding(
        padding: EdgeInsets.fromLTRB(
          20,
          4,
          20,
          MediaQuery.of(ctx).viewInsets.bottom + 24,
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              ur ? 'اعلان پوسٹ کریں' : 'Post a Notice',
              style: Theme.of(ctx).textTheme.titleLarge?.copyWith(
                fontWeight: FontWeight.w800,
              ),
            ),
            const SizedBox(height: 12),
            TextField(controller: titleCtrl, decoration: InputDecoration(labelText: ur ? 'عنوان' : 'Title')),
            const SizedBox(height: 10),
            TextField(controller: bodyCtrl, maxLines: 4, decoration: InputDecoration(labelText: ur ? 'تفصیل' : 'Notice Details')),
            const SizedBox(height: 16),
            FilledButton(
              style: FilledButton.styleFrom(
                minimumSize: const Size.fromHeight(46),
                backgroundColor: DisColors.slate900,
                foregroundColor: Colors.white,
              ),
              onPressed: () async {
                try {
                  await widget.api.createNotice(
                    title: titleCtrl.text.trim(),
                    body: bodyCtrl.text.trim(),
                    expiresAt: expStr,
                  );
                  if (ctx.mounted) Navigator.pop(ctx);
                  _snack(ur ? 'اعلان منظوری کے لیے جمع ہو گیا' : 'Notice submitted for review!');
                } catch (e) {
                  _snack(e.toString());
                }
              },
              child: Text(ur ? 'جمع کروائیں' : 'Submit Notice'),
            ),
          ],
        ),
      ),
    );
  }
}

/// Explains what is removed and returns the typed password, or null when cancelled.
class _DeleteAccountDialog extends StatefulWidget {
  final bool isUr;
  const _DeleteAccountDialog({required this.isUr});

  @override
  State<_DeleteAccountDialog> createState() => _DeleteAccountDialogState();
}

class _DeleteAccountDialogState extends State<_DeleteAccountDialog> {
  final _pass = TextEditingController();

  @override
  void dispose() {
    _pass.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    return AlertDialog(
      scrollable: true,
      title: Text(ur ? 'اکاؤنٹ حذف کریں؟' : 'Delete account?'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            ur
                ? 'آپ کی تفصیلات، عطیہ دہندہ کا اندراج، ملازمتیں، اعلانات اور آپ کے شامل کیے ہوئے کاروبار ہمیشہ کے لیے حذف ہو جائیں گے۔'
                : 'Your details, donor entry, jobs, notices and the businesses you added will be deleted for good.',
          ),
          const SizedBox(height: 14),
          TextField(
            controller: _pass,
            obscureText: true,
            decoration: InputDecoration(labelText: ur ? 'پاس ورڈ' : 'Password'),
          ),
        ],
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: Text(ur ? 'منسوخ کریں' : 'Cancel'),
        ),
        TextButton(
          style: TextButton.styleFrom(foregroundColor: DisColors.danger),
          onPressed: () {
            if (_pass.text.isNotEmpty) Navigator.pop(context, _pass.text);
          },
          child: Text(ur ? 'حذف کریں' : 'Delete'),
        ),
      ],
    );
  }
}

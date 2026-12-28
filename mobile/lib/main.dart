import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'screens/account_screen.dart';
import 'screens/ask_screen.dart';
import 'screens/calendar_screen.dart';
import 'screens/community_screen.dart';
import 'screens/directory_screen.dart';
import 'screens/donors_screen.dart';
import 'screens/home_screen.dart';
import 'screens/notices_screen.dart';
import 'screens/prayer_screen.dart';
import 'screens/ramadan_screen.dart';
import 'screens/welcome_screen.dart';
import 'services/api_client.dart';
import 'services/offline_cache.dart';
import 'theme/dis_theme.dart';
import 'widgets/dis_bottom_bar.dart';
import 'widgets/dis_drawer.dart';
import 'widgets/shimmer_box.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  SystemChrome.setSystemUIOverlayStyle(
    const SystemUiOverlayStyle(statusBarColor: Colors.transparent),
  );
  runApp(const DisApp());
}

class DisApp extends StatefulWidget {
  final DisApiClient? apiClient;
  final bool? showWelcomeOverride;
  const DisApp({super.key, this.apiClient, this.showWelcomeOverride});

  @override
  State<DisApp> createState() => _DisAppState();
}

class _DisAppState extends State<DisApp> {
  String _lang = 'en';
  bool _dark = false;
  bool _showWelcome = true;
  late final DisApiClient _api;

  @override
  void initState() {
    super.initState();
    _api = widget.apiClient ?? DisApiClient();
    if (widget.showWelcomeOverride != null) {
      _showWelcome = widget.showWelcomeOverride!;
    }
    _restorePrefs();
  }

  Future<void> _restorePrefs() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      // app 1.2 kept donor numbers on the phone for use without internet
      for (final k in prefs.getKeys().where((k) => k.startsWith('dis_cache_v1_donors_')).toList()) {
        await prefs.remove(k);
      }
      if (!mounted) return;
      final savedLang = prefs.getString('dis_lang');
      final savedDark = prefs.getBool('dis_dark');
      final savedToken = prefs.getString('dis_bearer_token');
      final seenWelcome = prefs.getBool('dis_seen_welcome') ?? false;
      setState(() {
        if (savedLang == 'ur' || savedLang == 'en') {
          _lang = savedLang!;
          _api.lang = _lang;
        }
        if (savedDark != null) _dark = savedDark;
        if (savedToken != null && savedToken.isNotEmpty) {
          _api.bearerToken = savedToken;
        }
        if (widget.showWelcomeOverride == null && seenWelcome) {
          _showWelcome = false;
        }
      });
    } catch (_) {}
  }

  Future<void> _finishWelcome() async {
    setState(() => _showWelcome = false);
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setBool('dis_seen_welcome', true);
    } catch (_) {}
  }

  Future<void> _toggleLang() async {
    setState(() {
      _lang = _lang == 'en' ? 'ur' : 'en';
      _api.lang = _lang;
    });
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString('dis_lang', _lang);
    } catch (_) {}
  }

  Future<void> _toggleDark() async {
    setState(() => _dark = !_dark);
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setBool('dis_dark', _dark);
    } catch (_) {}
  }

  @override
  Widget build(BuildContext context) {
    final isUr = _lang == 'ur';
    return MaterialApp(
      title: 'Apna Dera',
      debugShowCheckedModeBanner: false,
      theme: DisTheme.light(isUr: isUr),
      darkTheme: DisTheme.dark(isUr: isUr),
      themeMode: _dark ? ThemeMode.dark : ThemeMode.light,
      builder: (context, child) => Directionality(
        textDirection: isUr ? TextDirection.rtl : TextDirection.ltr,
        child: child ?? const SizedBox.shrink(),
      ),
      home: AnimatedSwitcher(
        duration: const Duration(milliseconds: 380),
        switchInCurve: Curves.easeOutCubic,
        switchOutCurve: Curves.easeInCubic,
        child: _showWelcome
            ? WelcomeScreen(
                key: const ValueKey('welcome'),
                isUr: isUr,
                onToggleLang: _toggleLang,
                onGetStarted: _finishWelcome,
              )
            : DisShell(
                key: const ValueKey('shell'),
                api: _api,
                isUr: isUr,
                isDark: _dark,
                onToggleLang: _toggleLang,
                onToggleDark: _toggleDark,
              ),
      ),
    );
  }
}

class DisShell extends StatefulWidget {
  final DisApiClient api;
  final bool isUr;
  final bool isDark;
  final VoidCallback onToggleLang;
  final VoidCallback onToggleDark;

  const DisShell({
    super.key,
    required this.api,
    required this.isUr,
    required this.isDark,
    required this.onToggleLang,
    required this.onToggleDark,
  });

  @override
  State<DisShell> createState() => _DisShellState();
}

class _DisShellState extends State<DisShell> with WidgetsBindingObserver {
  final _scaffoldKey = GlobalKey<ScaffoldState>();
  int _tab = 0;
  final Set<int> _visitedTabs = {0};
  int _communitySubTab = 0;
  String? _dirCategory;
  String? _dirQuery;

  Map<String, dynamic>? _bootstrap;
  bool _loading = true;
  bool _offline = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadBootstrap();
    WidgetsBinding.instance.addObserver(this);
    _notices();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  bool _away = false;

  /// Only a real return counts: a permission question also pauses the app for a moment, but does not hide it.
  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.paused) _away = true;
    if (state == AppLifecycleState.resumed && _away) {
      _away = false;
      _notices();
    }
  }

  bool _asking = false;

  /// One popup at most, never over a form or another page: blood this donor can help with, else a new important notice.
  Future<void> _notices() async {
    if (_asking) return;
    _asking = true;
    bool isUr() => widget.isUr;
    bool free() => mounted && (ModalRoute.of(context)?.isCurrent ?? false);
    try {
      if (await showBloodRequest(context, api: widget.api, isUr: isUr, free: free) || !mounted) return;
      await showImportantNotice(context, api: widget.api, isUr: isUr, free: free, onPost: () => _openAccount('notices'));
    } finally {
      _asking = false;
    }
  }

  Future<void> _loadBootstrap() async {
    setState(() {
      _loading = true;
      _error = null;
      _offline = false;
    });
    try {
      final data = await widget.api.bootstrap(includeRemote: true);
      await OfflineCache.save('bootstrap', data);
      if (!mounted) return;
      setState(() {
        _bootstrap = data;
        _loading = false;
      });
    } catch (e) {
      final cached = await OfflineCache.load('bootstrap');
      if (!mounted) return;
      if (cached != null) {
        setState(() {
          _bootstrap = cached.data;
          _offline = true;
          _loading = false;
        });
      } else {
        setState(() {
          _error = e.toString();
          _loading = false;
        });
      }
    }
  }

  List<Map<String, dynamic>> get _categories =>
      (_bootstrap?['categories'] as List? ?? [])
          .map((e) => Map<String, dynamic>.from(e as Map))
          .toList();

  void _selectTab(int i) {
    if (_tab == i) return;
    HapticFeedback.selectionClick();
    setState(() {
      _visitedTabs.add(i);
      _tab = i;
    });
  }

  void _openCommunity(int sub) {
    HapticFeedback.selectionClick();
    setState(() {
      _communitySubTab = sub;
      _visitedTabs.add(3);
      _tab = 3;
    });
  }

  bool get _ramadanOpen => (_bootstrap?['prayer'] as Map?)?['ramadan_open'] == true;

  void _openCalendar() => Navigator.of(context).push(DisPageRoute<void>(builder: (_) => CalendarScreen(api: widget.api, isUr: widget.isUr, ramadanOpen: _ramadanOpen)));

  void _openRamadan() => Navigator.of(context).push(DisPageRoute<void>(builder: (_) => RamadanScreen(api: widget.api, isUr: widget.isUr)));

  void _openAccount([String? open]) {
    HapticFeedback.lightImpact();
    Navigator.of(context).push(
      DisPageRoute<void>(
        builder: (_) => AccountScreen(
          api: widget.api,
          categories: _categories,
          isUr: widget.isUr,
          open: open,
          onAuthChanged: () {
            if (mounted) setState(() {});
          },
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final titles = ur
        ? ['ہوم', 'تلاش کریں', 'لہر سے پوچھیں', 'شہر و کمیونٹی', 'نماز اور ترتیبات']
        : ['Home', 'Explore', 'Ask Lehar', 'City & Rates', 'Prayer & More'];

    return Scaffold(
      key: _scaffoldKey,
      extendBody: true,
      backgroundColor: widget.isDark ? const Color(0xFF0A111F) : const Color(0xFFF4F7FA),
      drawer: DisDrawer(
        isUr: ur,
        isDark: widget.isDark,
        isLoggedIn: widget.api.isLoggedIn,
        currentTab: _tab,
        onSelectTab: _selectTab,
        onOpenAccount: _openAccount,
        onToggleLang: widget.onToggleLang,
        onToggleDark: widget.onToggleDark,
        onOpenCalendar: _openCalendar,
        onOpenRamadan: _ramadanOpen ? _openRamadan : null,
      ),
      // Home, Ask DIS, and Prayer own their full-bleed / unified headers; Explore & City use theme-aware AppBar.
      appBar: (_tab == 0 || _tab == 2 || _tab == 4)
          ? null
          : AppBar(
              backgroundColor:
                  widget.isDark ? const Color(0xFF0A111F) : const Color(0xFFF4F7FA),
              foregroundColor: widget.isDark ? Colors.white : DisColors.ink,
              title: Text(
                titles[_tab],
                style: TextStyle(
                  color: widget.isDark ? Colors.white : DisColors.ink,
                  fontWeight: FontWeight.w800,
                  fontSize: 21,
                  letterSpacing: -0.4,
                ),
              ),
              actions: [
                IconButton(
                  tooltip: ur ? 'میرا اکاؤنٹ' : 'My Account',
                  onPressed: _openAccount,
                  icon: Icon(
                    widget.api.isLoggedIn
                        ? Icons.account_circle_rounded
                        : Icons.account_circle_outlined,
                    size: 23,
                    color: widget.api.isLoggedIn
                        ? (widget.isDark ? const Color(0xFF34D399) : DisColors.brand)
                        : (widget.isDark ? Colors.white70 : DisColors.slate700),
                  ),
                ),
              ],
            ),
      body: Stack(
        children: [
          _tabPane(
            0,
            HomeScreen(
              api: widget.api,
              bootstrap: _bootstrap,
              loading: _loading,
              offline: _offline,
              error: _error,
              isUr: ur,
              isLoggedIn: widget.api.isLoggedIn,
              onRefresh: _loadBootstrap,
              onOpenDrawer: () => _scaffoldKey.currentState?.openDrawer(),
              onOpenAccount: _openAccount,
              onToggleLang: widget.onToggleLang,
              onOpenDirectory: (cat, q) {
                HapticFeedback.selectionClick();
                setState(() {
                  _dirCategory = cat;
                  _dirQuery = q;
                  _visitedTabs.add(1);
                  _tab = 1;
                });
              },
              onOpenAsk: () => _selectTab(2),
              onOpenCommunity: _openCommunity,
              onOpenPrayer: () => _selectTab(4),
              onOpenRamadan: _ramadanOpen ? _openRamadan : null,
            ),
          ),
          if (_visitedTabs.contains(1))
            _tabPane(
              1,
              DirectoryScreen(
                api: widget.api,
                categories: _categories,
                isUr: ur,
                initialCategory: _dirCategory,
                initialQuery: _dirQuery,
              ),
            ),
          if (_visitedTabs.contains(2))
            _tabPane(
              2,
              AskScreen(
                api: widget.api,
                isUr: ur,
                onOpenDrawer: () => _scaffoldKey.currentState?.openDrawer(),
                onOpenDonors: () => _openCommunity(1),
                onOpenRates: () => _openCommunity(0),
              ),
            ),
          if (_visitedTabs.contains(3))
            _tabPane(
              3,
              CommunityScreen(
                api: widget.api,
                isUr: ur,
                initialSubTab: _communitySubTab,
                onOpenAccount: _openAccount,
                onSubTab: (i) => _communitySubTab = i,
                onPost: _openAccount,
              ),
            ),
          if (_visitedTabs.contains(4))
            _tabPane(
              4,
              PrayerScreen(
                bootstrap: _bootstrap,
                isUr: ur,
                isDark: widget.isDark,
                onOpenDrawer: () => _scaffoldKey.currentState?.openDrawer(),
                onToggleLang: widget.onToggleLang,
                onToggleDark: widget.onToggleDark,
                onOpenCalendar: _openCalendar,
                onOpenRamadan: _ramadanOpen ? _openRamadan : null,
              ),
            ),
        ],
      ),
      bottomNavigationBar: DisBottomBar(
        currentIndex: _tab,
        isUr: ur,
        onTap: _selectTab,
      ),
    );
  }

  Widget _tabPane(int index, Widget child) {
    final active = _tab == index;
    return IgnorePointer(
      ignoring: !active,
      child: AnimatedOpacity(
        opacity: active ? 1.0 : 0.0,
        duration: const Duration(milliseconds: 220),
        curve: Curves.easeOutCubic,
        child: AnimatedSlide(
          offset: active ? Offset.zero : const Offset(0, 0.015),
          duration: const Duration(milliseconds: 220),
          curve: Curves.easeOutCubic,
          child: TickerMode(enabled: active, child: child),
        ),
      ),
    );
  }
}

import 'dart:async';
import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import '../services/api_client.dart';
import '../services/offline_cache.dart';
import '../theme/module_style.dart';
import '../widgets/business_card.dart';
import '../widgets/entry_form.dart';
import '../widgets/module_frame.dart';
import '../widgets/shimmer_box.dart';

/// One screen for every business type; without a [category] it searches all of them. Loads 20 at a time while scrolling.
class BusinessModuleScreen extends StatefulWidget {
  final DisApiClient api;
  final String? category;
  final bool isUr;
  final VoidCallback? onAdd;

  const BusinessModuleScreen({super.key, required this.api, required this.category, required this.isUr, this.onAdd});

  @override
  State<BusinessModuleScreen> createState() => _BusinessModuleScreenState();
}

class _BusinessModuleScreenState extends State<BusinessModuleScreen> {
  static const _perPage = 20;

  final _search = TextEditingController();
  final _scroll = ScrollController();
  Timer? _typing;
  String _sub = '';
  bool _nearMe = false;
  double? _lat;
  double? _lng;
  bool _loading = true;
  bool _offline = false;
  String? _error;
  List<Map<String, dynamic>> _items = [];
  int _total = 0;
  int _request = 0;

  // the next page
  int _page = 1;
  bool _loadingMore = false, _moreFailed = false, _end = false;

  /// What the server offers here, and the filters switched on, such as 'f_for-girls' or 'verified'.
  List<Map<String, dynamic>> _filters = [];
  List<SubmenuItem> _submenu = [];
  final Set<String> _on = {};

  @override
  void initState() {
    super.initState();
    final scope = ModuleScope.read(context);
    _sub = scope?.sub ?? '';
    _search.text = scope?.q ?? '';
    _on.addAll([for (final e in (scope?.filters ?? const {}).entries) if (e.value == '1') e.key]);
    _fetch();
  }

  @override
  void didUpdateWidget(covariant BusinessModuleScreen old) {
    super.didUpdateWidget(old);
    if (widget.isUr != old.isUr) _fetch(); // details and filters come in the reader's language
  }

  @override
  void dispose() {
    _typing?.cancel();
    _search.dispose();
    _scroll.dispose();
    super.dispose();
  }

  String get _cacheKey =>
      'listings_${widget.isUr ? 'ur' : 'en'}_${widget.category ?? "all"}_${_sub}_${_search.text.trim().toLowerCase()}${(_on.toList()..sort()).map((f) => '_$f').join()}';

  List<Map<String, dynamic>> _maps(Object? list) => [for (final e in list as List? ?? const []) Map<String, dynamic>.from(e as Map)];

  Future<Map<String, dynamic>> _ask(int page) => widget.api.listings(
        q: _search.text,
        category: widget.category,
        lat: _nearMe ? _lat : null,
        lng: _nearMe ? _lng : null,
        page: page,
        perPage: _perPage,
        filters: _on,
        sub: _sub,
      );

  void _show(Map<String, dynamic> res, {required bool offline}) {
    _items = [for (final b in _maps(res['items'])) offline ? {...b, 'open': null} : b]; // "open now" was true back then
    final menu = {for (final s in _maps(res['submenu'])) '${s['value']}'};
    _filters = [ // not the detail that the submenu already offers
      for (final f in _maps(res['filters']))
        if (_maps(f['options']).isEmpty || !_maps(f['options']).every((o) => menu.contains('${o['value']}'))) f,
    ];
    _submenu = [for (final s in _maps(res['submenu'])) ('${s['value']}', '${s['label']}', s['count'] as int?)];
    _total = offline ? _items.length : (res['total'] as num?)?.toInt() ?? _items.length; // only the first page is saved
    _offline = offline;
    _loading = false;
    _page = 1;
    _loadingMore = _moreFailed = false;
    _end = offline || _items.length >= _total;
  }

  Future<void> _fetch() async {
    final mine = ++_request; // a slow older answer must not replace a newer one
    final key = _cacheKey;
    setState(() {
      _loading = true;
      _error = null;
      _offline = false;
    });
    Map<String, dynamic>? res;
    Object? problem;
    try {
      res = await _ask(1);
      await OfflineCache.save(key, res);
    } catch (e) {
      problem = e;
      res = (await OfflineCache.load(key))?.data;
    }
    if (!mounted || mine != _request) return;
    setState(() {
      if (res != null) {
        _show(res, offline: problem != null);
      } else {
        _error = problem is ApiException ? problem.message : (widget.isUr ? 'انٹرنیٹ نہیں ہے۔ دوبارہ کوشش کریں۔' : 'No internet connection. Please try again.');
        _loading = false;
      }
    });
    if (_scroll.hasClients) _scroll.jumpTo(0);
  }

  Future<void> _more({bool again = false}) async {
    if (_loading || _loadingMore || _end || (_moreFailed && !again)) return;
    final mine = _request;
    setState(() {
      _loadingMore = true;
      _moreFailed = false;
    });
    List<Map<String, dynamic>>? got;
    try {
      got = _maps((await _ask(_page + 1))['items']);
    } catch (_) {}
    if (!mounted || mine != _request) return;
    setState(() {
      _loadingMore = false;
      if (got == null) {
        _moreFailed = true;
        return;
      }
      _page++;
      final seen = {for (final b in _items) b['id']};
      final fresh = got.where((b) => !seen.contains(b['id'])).toList();
      _items = [..._items, ...fresh];
      _end = got.length < _perPage || fresh.isEmpty || _items.length >= _total;
    });
  }

  bool _onScroll(ScrollMetrics m) {
    if (m.axis == Axis.vertical && m.extentAfter < 600) _more();
    return false;
  }

  Future<void> _toggleNearMe() async {
    final ur = widget.isUr;
    if (_nearMe) {
      _nearMe = false;
      _fetch();
      return;
    }
    try {
      if (!await Geolocator.isLocationServiceEnabled()) {
        _snack(ur ? 'براہ کرم لوکیشن سروس آن کریں' : 'Please turn on Location services');
        return;
      }
      var perm = await Geolocator.checkPermission();
      if (perm == LocationPermission.denied) perm = await Geolocator.requestPermission();
      if (perm == LocationPermission.denied || perm == LocationPermission.deniedForever) {
        _snack(ur ? 'لوکیشن کی اجازت درکار ہے' : 'Location permission is needed for Near Me');
        return;
      }
      final pos = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(accuracy: LocationAccuracy.medium, timeLimit: Duration(seconds: 8)),
      );
      if (!mounted) return;
      _lat = pos.latitude;
      _lng = pos.longitude;
      _nearMe = true;
      _fetch();
    } catch (e) {
      _snack(ur ? 'لوکیشن حاصل نہیں ہو سکی' : 'Could not get GPS location');
    }
  }

  void _snack(String msg) {
    if (mounted) ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
  }

  void _toggle(String filter, {String? insteadOf}) {
    final on = _on.contains(filter);
    if (insteadOf != null) _on.removeWhere((k) => k.startsWith('$insteadOf-'));
    on ? _on.remove(filter) : _on.add(filter);
    _fetch();
  }

  /// Near me and checked places, then one pill per tick; a detail with a single answer opens its choices.
  List<Widget> _pills(bool ur) {
    final pills = <Widget>[
      _pill(ur ? 'قریب' : 'Near me', _nearMe, _toggleNearMe, icon: Icons.near_me_outlined),
      _pill(ur ? 'تصدیق شدہ' : 'Verified', _on.contains('verified'), () => _toggle('verified')),
    ];
    for (final f in _filters) {
      final name = '${f['name']}';
      final label = '${f['label']}';
      final options = {for (final o in _maps(f['options'])) '$name-${o['value']}': '${o['label']}'};
      if (options.isEmpty) {
        pills.add(_pill(label, _on.contains(name), () => _toggle(name)));
      } else if (f['single'] == true) {
        final chosen = options.keys.where(_on.contains).firstOrNull;
        pills.add(_pill(chosen == null ? label : '$label: ${options[chosen]}', chosen != null, () => _pickOne(name, label, options, chosen), icon: Icons.expand_more_rounded));
      } else {
        for (final e in options.entries) {
          pills.add(_pill(e.value, _on.contains(e.key), () => _toggle(e.key)));
        }
      }
    }
    if (_on.isNotEmpty) {
      pills.add(TextButton(
        style: TextButton.styleFrom(foregroundColor: disAccent(context)),
        onPressed: () {
          _on.clear();
          _fetch();
        },
        child: Text(ur ? 'فلٹر ہٹائیں' : 'Clear filters'),
      ));
    }
    return pills;
  }

  /// Tapping the chosen one again takes the filter away.
  void _pickOne(String name, String label, Map<String, String> options, String? chosen) {
    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (ctx) => SafeArea(
        child: ListView(
          shrinkWrap: true,
          children: [
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: Text(label, style: Theme.of(ctx).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
            ),
            for (final e in options.entries)
              ListTile(
                title: Text(e.value),
                selected: e.key == chosen,
                trailing: e.key == chosen ? const Icon(Icons.check_rounded) : null,
                onTap: () {
                  Navigator.pop(ctx);
                  _toggle(e.key, insteadOf: name);
                },
              ),
          ],
        ),
      ),
    );
  }

  Widget _pill(String label, bool on, VoidCallback onTap, {IconData? icon}) {
    final theme = Theme.of(context);
    final accent = disAccent(context);
    final fg = on ? accent : theme.colorScheme.onSurface;
    return Padding(
      padding: const EdgeInsetsDirectional.only(end: 8),
      child: Semantics(
        button: true,
        selected: on,
        child: Material(
          color: on ? accent.withValues(alpha: 0.12) : theme.cardTheme.color ?? theme.colorScheme.surface,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(11), side: BorderSide(color: on ? accent : theme.colorScheme.outlineVariant)),
          child: InkWell(
            borderRadius: BorderRadius.circular(11),
            onTap: onTap,
            child: Container(
              constraints: const BoxConstraints(minHeight: 40),
              padding: const EdgeInsets.symmetric(horizontal: 12),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                spacing: 4,
                children: [
                  Text(label, style: TextStyle(fontWeight: FontWeight.w600, fontSize: 13.5, color: fg)),
                  if (icon != null) Icon(icon, size: 17, color: fg),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _tail(bool ur) {
    if (_moreFailed) {
      return Column(
        children: [
          Text(ur ? 'باقی فہرست نہیں آ سکی۔' : 'The rest could not be loaded.'),
          TextButton(onPressed: () => _more(again: true), child: Text(ur ? 'دوبارہ کوشش کریں' : 'Try again')),
        ],
      );
    }
    return _end ? const SizedBox() : const Padding(padding: EdgeInsets.all(16), child: Center(child: CircularProgressIndicator()));
  }

  Widget _message(String text, {bool retry = false}) => ListView(
        padding: const EdgeInsets.fromLTRB(24, 60, 24, moduleListEnd),
        children: [
          Text(text, textAlign: TextAlign.center, style: const TextStyle(height: 1.5)),
          if (retry) Center(child: TextButton(onPressed: _fetch, child: Text(widget.isUr ? 'دوبارہ کوشش کریں' : 'Try again'))),
        ],
      );

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final theme = Theme.of(context);
    final muted = theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant, fontSize: 13);
    return ModuleFrame(
      isUr: ur,
      search: _search,
      searchHint: ur ? 'نام، سڑک یا خدمت تلاش کریں' : 'Search name, road or service',
      onSearch: (_) {
        _typing?.cancel();
        _typing = Timer(const Duration(milliseconds: 450), _fetch);
      },
      submenu: _submenu.isEmpty ? const [] : [('', ur ? 'سب' : 'All', null), ..._submenu],
      selected: _sub,
      onSelect: (v) {
        _sub = v;
        _fetch();
      },
      onAdd: widget.onAdd,
      addLabel: ur ? 'کاروبار شامل کریں' : 'Add a business',
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SingleChildScrollView(scrollDirection: Axis.horizontal, padding: const EdgeInsets.fromLTRB(16, 12, 16, 0), child: Row(children: _pills(ur))),
          Padding(
            padding: const EdgeInsets.fromLTRB(18, 10, 18, 8),
            child: Text(
              [
                if (!_loading && _error == null) ur ? (_total == 1 ? '1 مقام' : '$_total مقامات') : (_total == 1 ? '1 place' : '$_total places'),
                if (_offline) ur ? 'محفوظ شدہ نقل' : 'Saved copy',
                if (_on.any((f) => f.startsWith('f_'))) ur ? 'جن کاروباروں کی تفصیلات ہمیں معلوم نہیں وہ اس فہرست میں نہیں۔' : 'Businesses whose details we do not know are not in this list.',
              ].join(' · '),
              style: muted,
            ),
          ),
          Expanded(
            child: _loading
                ? const DirectorySkeletonList()
                : _error != null
                    ? _message(_error!, retry: true)
                    : _items.isEmpty
                        ? _message(ur ? 'کوئی نتیجہ نہیں ملا' : 'No places found')
                        : RefreshIndicator(
                            onRefresh: _fetch,
                            child: NotificationListener<ScrollMetricsNotification>(
                              onNotification: (n) => _onScroll(n.metrics), // a tall screen the first page does not fill
                              child: NotificationListener<ScrollUpdateNotification>(
                                onNotification: (n) => _onScroll(n.metrics),
                                child: ListView.separated(
                                  controller: _scroll,
                                  physics: const AlwaysScrollableScrollPhysics(),
                                  padding: const EdgeInsets.fromLTRB(16, 0, 16, moduleListEnd),
                                  itemCount: _items.length + 1,
                                  separatorBuilder: (_, _) => const SizedBox(height: 12),
                                  itemBuilder: (_, i) => i == _items.length ? _tail(ur) : BusinessCard(item: _items[i], isUr: ur, api: widget.api),
                                ),
                              ),
                            ),
                          ),
          ),
        ],
      ),
    );
  }
}

/// Explore: one search across all businesses, and a tile for each type.
class ExploreScreen extends StatefulWidget {
  final List<Map<String, dynamic>> categories;
  final bool isUr;
  final void Function(String module, {String q}) onOpen;

  /// Loads the start-up data again; null while it is loading.
  final VoidCallback? onRetry;
  const ExploreScreen({super.key, required this.categories, required this.isUr, required this.onOpen, this.onRetry});

  @override
  State<ExploreScreen> createState() => _ExploreScreenState();
}

class _ExploreScreenState extends State<ExploreScreen> {
  final _search = TextEditingController();

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  void _go() {
    final q = _search.text.trim();
    if (q.isEmpty) return;
    FocusScope.of(context).unfocus();
    widget.onOpen('all', q: q);
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    return ListView(
      padding: EdgeInsets.fromLTRB(16, 6, 16, MediaQuery.paddingOf(context).bottom + 12),
      children: [
        TextField(
          controller: _search,
          maxLength: 100,
          textInputAction: TextInputAction.search,
          onSubmitted: (_) => _go(),
          decoration: InputDecoration(
            hintText: ur ? 'تمام کاروباروں میں تلاش کریں' : 'Search all businesses',
            prefixIcon: const Icon(Icons.search_rounded),
            suffixIcon: IconButton(tooltip: ur ? 'تلاش کریں' : 'Search', onPressed: _go, icon: const Icon(Icons.arrow_forward_rounded)),
            counterText: '',
          ),
        ),
        const SizedBox(height: 12),
        if (widget.categories.isEmpty && widget.onRetry != null) ...[
          const SizedBox(height: 30),
          Text(ur ? 'انٹرنیٹ نہیں ہے۔ دوبارہ کوشش کریں۔' : 'No internet connection. Please try again.', textAlign: TextAlign.center),
          Center(child: TextButton(onPressed: widget.onRetry, child: Text(ur ? 'دوبارہ کوشش کریں' : 'Try again'))),
        ],
        ModuleTiles(
          isUr: ur,
          onOpen: (id) => widget.onOpen(id),
          tiles: [
            for (final c in widget.categories)
              (
                id: '${c['slug']}',
                style: moduleStyle('${c['slug']}', widget.categories),
                line: switch (c['count']) { final int n when n > 0 => ur ? (n == 1 ? '1 مقام' : '$n مقامات') : (n == 1 ? '1 place' : '$n places'), _ => null },
              ),
          ],
        ),
      ],
    );
  }
}

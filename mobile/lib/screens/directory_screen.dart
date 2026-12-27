import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import '../services/api_client.dart';
import '../services/offline_cache.dart';
import '../theme/dis_theme.dart';
import '../widgets/business_card.dart';
import '../widgets/shimmer_box.dart';

class DirectoryScreen extends StatefulWidget {
  final DisApiClient api;
  final List<Map<String, dynamic>> categories;
  final bool isUr;
  final String? initialCategory;
  final String? initialQuery;

  const DirectoryScreen({
    super.key,
    required this.api,
    required this.categories,
    required this.isUr,
    this.initialCategory,
    this.initialQuery,
  });

  @override
  State<DirectoryScreen> createState() => _DirectoryScreenState();
}

class _DirectoryScreenState extends State<DirectoryScreen> {
  final _searchCtrl = TextEditingController();
  String? _selectedCategory;
  bool _nearMe = false;
  bool _verifiedOnly = false;
  double? _lat;
  double? _lng;
  bool _loading = true;
  bool _offline = false;
  String? _error;
  List<Map<String, dynamic>> _items = [];
  int _total = 0;
  int _request = 0;

  /// The filters the server offers for this category, and those switched on, such as 'f_for-girls'.
  List<Map<String, dynamic>> _filters = [];
  final Set<String> _on = {};

  @override
  void initState() {
    super.initState();
    _selectedCategory = widget.initialCategory;
    if (widget.initialQuery != null) _searchCtrl.text = widget.initialQuery!;
    _fetch();
  }

  @override
  void didUpdateWidget(covariant DirectoryScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.initialCategory != oldWidget.initialCategory ||
        widget.initialQuery != oldWidget.initialQuery) {
      if (widget.initialQuery != null) _searchCtrl.text = widget.initialQuery!;
      _choose(widget.initialCategory);
    } else if (widget.isUr != oldWidget.isUr) {
      _fetch(); // details and filters come in the reader's language
    }
  }

  @override
  void dispose() {
    _searchCtrl.dispose();
    super.dispose();
  }

  String get _cacheKey =>
      'listings_${widget.isUr ? 'ur' : 'en'}_${_selectedCategory ?? "all"}_${_searchCtrl.text.trim().toLowerCase()}${(_on.toList()..sort()).map((f) => '_$f').join()}';

  /// Another category has other filters.
  void _choose(String? category) {
    if (category != _selectedCategory) {
      _on.clear();
      _filters = [];
    }
    _selectedCategory = category;
    _fetch();
  }

  List<Map<String, dynamic>> _maps(Object? list) => [for (final e in list as List? ?? const []) Map<String, dynamic>.from(e as Map)];

  Future<void> _fetch() async {
    final mine = ++_request; // a slow older answer must not replace a newer one
    final key = _cacheKey;
    setState(() {
      _loading = true;
      _error = null;
      _offline = false;
    });
    try {
      final res = await widget.api.listings(
        q: _searchCtrl.text.trim().isEmpty ? null : _searchCtrl.text.trim(),
        category: _selectedCategory,
        lat: _nearMe ? _lat : null,
        lng: _nearMe ? _lng : null,
        perPage: 40,
        filters: _on,
      );
      await OfflineCache.save(key, res);
      if (!mounted || mine != _request) return;
      setState(() {
        _items = _maps(res['items']);
        _filters = _maps(res['filters']);
        _total = (res['total'] as num?)?.toInt() ?? _items.length;
        _loading = false;
      });
    } catch (e) {
      final cached = await OfflineCache.load(key);
      if (!mounted || mine != _request) return;
      if (cached != null) {
        setState(() {
          _items = [for (final b in _maps(cached.data['items'])) {...b, 'open': null}]; // "open now" was true back then
          _filters = _maps(cached.data['filters']);
          _total = (cached.data['total'] as num?)?.toInt() ?? _items.length;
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

  Future<void> _toggleNearMe() async {
    if (_nearMe) {
      setState(() => _nearMe = false);
      _fetch();
      return;
    }

    try {
      final enabled = await Geolocator.isLocationServiceEnabled();
      if (!enabled) {
        _snack(widget.isUr
            ? 'براہ کرم لوکیشن سروس آن کریں'
            : 'Please turn on Location services');
        return;
      }
      var perm = await Geolocator.checkPermission();
      if (perm == LocationPermission.denied) {
        perm = await Geolocator.requestPermission();
      }
      if (perm == LocationPermission.denied ||
          perm == LocationPermission.deniedForever) {
        _snack(widget.isUr
            ? 'لوکیشن کی اجازت درکار ہے'
            : 'Location permission is needed for Near Me');
        return;
      }
      final pos = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(
          accuracy: LocationAccuracy.medium,
          timeLimit: Duration(seconds: 8),
        ),
      );
      if (!mounted) return;
      setState(() {
        _lat = pos.latitude;
        _lng = pos.longitude;
        _nearMe = true;
      });
      _fetch();
    } catch (e) {
      _snack(widget.isUr ? 'لوکیشن حاصل نہیں ہو سکی' : 'Could not get GPS location');
    }
  }

  void _snack(String msg) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
  }

  void _openFilterSheet() {
    final ur = widget.isUr;
    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setM) => SafeArea(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(20, 4, 20, 24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  ur ? 'فلٹر اور ترتیب' : 'Filter & Sort',
                  style: Theme.of(ctx).textTheme.titleLarge?.copyWith(
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const SizedBox(height: 12),
                SwitchListTile(
                  contentPadding: EdgeInsets.zero,
                  title: Text(ur ? 'صرف تصدیق شدہ مقامات' : 'Verified places only'),
                  value: _verifiedOnly,
                  onChanged: (v) {
                    setM(() => _verifiedOnly = v);
                    setState(() {});
                  },
                ),
                SwitchListTile(
                  contentPadding: EdgeInsets.zero,
                  title: Text(ur ? 'قریب ترین پہلے دکھائیں (GPS)' : 'Sort by nearest (GPS)'),
                  value: _nearMe,
                  onChanged: (_) {
                    Navigator.pop(ctx);
                    _toggleNearMe();
                  },
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final fg = isDark ? Colors.white : DisColors.ink;
    final fgMuted = isDark ? Colors.white.withValues(alpha: 0.6) : DisColors.slate500;
    final fieldBg = isDark ? Colors.white.withValues(alpha: 0.08) : Colors.white;
    final fieldBorder = isDark ? Colors.white.withValues(alpha: 0.14) : const Color(0xFFE2E8F0);
    final visibleItems = _verifiedOnly
        ? _items.where((b) => b['verified'] == true).toList()
        : _items;

    return Container(
      decoration: BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomRight,
          colors: isDark
              ? const [Color(0xFF0A111F), Color(0xFF0C1828), Color(0xFF0A2428)]
              : const [Color(0xFFF6F8FB), Color(0xFFF3F6FA), Color(0xFFF4F8F7)],
        ),
      ),
      child: Column(
        children: [
          // Crisp Search Bar + Separate Near Me Button
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 6, 16, 12),
            child: Row(
              children: [
                Expanded(
                  child: Container(
                    height: 46,
                    decoration: BoxDecoration(
                      color: fieldBg,
                      borderRadius: BorderRadius.circular(14),
                      border: Border.all(color: fieldBorder),
                      boxShadow: isDark
                          ? null
                          : [
                              BoxShadow(
                                color: DisColors.slate900.withValues(alpha: 0.03),
                                blurRadius: 8,
                                offset: const Offset(0, 2),
                              ),
                            ],
                    ),
                    child: TextField(
                      controller: _searchCtrl,
                      style: TextStyle(color: fg, fontSize: 14),
                      textInputAction: TextInputAction.search,
                      onSubmitted: (_) => _fetch(),
                      decoration: InputDecoration(
                        hintText: ur
                            ? 'نام، علاقہ، دکانیں، خدمات تلاش کریں...'
                            : 'Search name, area, shops, services...',
                        hintStyle: TextStyle(color: fgMuted, fontSize: 13.5),
                        prefixIcon: Icon(Icons.search_rounded, size: 20, color: fgMuted),
                        suffixIcon: _searchCtrl.text.isNotEmpty
                            ? IconButton(
                                icon: Icon(Icons.close, size: 18, color: fgMuted),
                                onPressed: () {
                                  _searchCtrl.clear();
                                  _fetch();
                                },
                              )
                            : IconButton(
                                tooltip: ur ? 'فلٹر' : 'Filter',
                                icon: Icon(
                                  Icons.tune_rounded,
                                  size: 19,
                                  color: _verifiedOnly ? DisColors.blue : fgMuted,
                                ),
                                onPressed: _openFilterSheet,
                              ),
                        border: InputBorder.none,
                        enabledBorder: InputBorder.none,
                        focusedBorder: InputBorder.none,
                        filled: false,
                        contentPadding: const EdgeInsets.symmetric(vertical: 12),
                      ),
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                GestureDetector(
                  onTap: _toggleNearMe,
                  child: Container(
                    height: 46,
                    padding: const EdgeInsets.symmetric(horizontal: 13),
                    decoration: BoxDecoration(
                      color: _nearMe
                          ? (isDark
                              ? const Color(0xFF38BDF8).withValues(alpha: 0.22)
                              : DisColors.blueSoft)
                          : fieldBg,
                      borderRadius: BorderRadius.circular(14),
                      border: Border.all(
                        color: _nearMe
                            ? (isDark ? const Color(0xFF38BDF8) : DisColors.blue)
                            : fieldBorder,
                      ),
                      boxShadow: isDark
                          ? null
                          : [
                              BoxShadow(
                                color: DisColors.slate900.withValues(alpha: 0.03),
                                blurRadius: 8,
                                offset: const Offset(0, 2),
                              ),
                            ],
                    ),
                    child: Row(
                      children: [
                        Icon(
                          Icons.near_me_outlined,
                          size: 16,
                          color: _nearMe
                              ? (isDark ? const Color(0xFF38BDF8) : DisColors.blue)
                              : fg,
                        ),
                        const SizedBox(width: 5),
                        Text(
                          ur ? 'قریب' : 'Near Me',
                          style: TextStyle(
                            color: _nearMe
                                ? (isDark ? const Color(0xFF38BDF8) : DisColors.blue)
                                : fg,
                            fontWeight: FontWeight.w700,
                            fontSize: 13,
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          ),

          // Softly-Tinted Stadium Category Pills
          SizedBox(
            height: 36,
            child: ListView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: 16),
              children: [
                _catPill(
                  context,
                  label: ur ? 'سب' : 'All',
                  selected: _selectedCategory == null,
                  tint: null,
                  onTap: () => _choose(null),
                ),
                ...widget.categories.map((c) {
                  final slug = c['slug']?.toString() ?? '';
                  final style = disCategoryStyle(c['icon']?.toString() ?? slug);
                  final label = ur && (c['name_ur']?.toString().isNotEmpty ?? false)
                      ? c['name_ur'].toString()
                      : (c['name_en']?.toString() ?? slug);
                  return _catPill(
                    context,
                    label: label,
                    selected: _selectedCategory == slug,
                    tint: style.fg,
                    onTap: () => _choose(slug),
                  );
                }),
              ],
            ),
          ),

          if (_filters.isNotEmpty || _on.isNotEmpty) _filterRow(ur),

          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
            child: Row(
              children: [
                Text(
                  ur ? '$_total مقامات' : '$_total places',
                  style: TextStyle(
                    color: fgMuted,
                    fontSize: 12.5,
                    fontWeight: FontWeight.w600,
                  ),
                ),
                if (_offline) ...[
                  const SizedBox(width: 8),
                  Text(
                    ur ? '• آف لائن' : '• Offline cache',
                    style: TextStyle(
                      fontSize: 12,
                      color: isDark ? const Color(0xFFFBBF24) : DisColors.amber,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ],
                if (_verifiedOnly) ...[
                  const SizedBox(width: 8),
                  Text(
                    ur ? '• تصدیق شدہ' : '• Verified',
                    style: const TextStyle(
                      fontSize: 12,
                      color: DisColors.blue,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ],
              ],
            ),
          ),

          if (_on.isNotEmpty)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
              child: Align(
                alignment: AlignmentDirectional.centerStart,
                child: Text(
                  ur ? 'جن کاروباروں کی تفصیلات ہمیں معلوم نہیں وہ اس فہرست میں نہیں۔' : 'Businesses whose details we do not know are not in this list.',
                  style: TextStyle(color: fgMuted, fontSize: 12.5),
                ),
              ),
            ),

          Expanded(
            child: _loading
                ? const DirectorySkeletonList()
                : _error != null
                    ? Center(
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(_error!, textAlign: TextAlign.center, style: TextStyle(color: fgMuted)),
                            const SizedBox(height: 12),
                            FilledButton(
                              onPressed: _fetch,
                              child: Text(ur ? 'دوبارہ کوشش کریں' : 'Retry'),
                            ),
                          ],
                        ),
                      )
                    : visibleItems.isEmpty
                        ? Center(
                            child: Text(
                              ur ? 'کوئی نتیجہ نہیں ملا' : 'No places found',
                              style: TextStyle(color: fgMuted, fontSize: 15),
                            ),
                          )
                        : RefreshIndicator(
                            onRefresh: _fetch,
                            child: ListView.separated(
                              padding: const EdgeInsets.fromLTRB(16, 2, 16, 100),
                              itemCount: visibleItems.length,
                              separatorBuilder: (_, __) => const SizedBox(height: 12),
                              itemBuilder: (_, i) => BusinessCard(
                                item: visibleItems[i],
                                isUr: ur,
                                api: widget.api,
                              ),
                            ),
                          ),
          ),
        ],
      ),
    );
  }

  void _toggle(String filter, {String? insteadOf}) {
    final on = _on.contains(filter);
    if (insteadOf != null) _on.removeWhere((k) => k.startsWith('$insteadOf-'));
    on ? _on.remove(filter) : _on.add(filter);
    _fetch();
  }

  /// One pill per tick; a detail with a single answer opens its choices.
  Widget _filterRow(bool ur) {
    final pills = <Widget>[];
    for (final f in _filters) {
      final name = '${f['name']}';
      final label = '${f['label']}';
      final options = {for (final o in _maps(f['options'])) '$name-${o['value']}': '${o['label']}'};
      if (options.isEmpty) {
        pills.add(_catPill(context, label: label, selected: _on.contains(name), tint: null, onTap: () => _toggle(name)));
      } else if (f['single'] == true) {
        final chosen = options.keys.where(_on.contains).firstOrNull;
        pills.add(_catPill(
          context,
          label: chosen == null ? label : '$label: ${options[chosen]}',
          selected: chosen != null,
          tint: null,
          icon: Icons.expand_more_rounded,
          onTap: () => _pickOne(name, label, options, chosen),
        ));
      } else {
        for (final e in options.entries) {
          pills.add(_catPill(context, label: e.value, selected: _on.contains(e.key), tint: null, onTap: () => _toggle(e.key)));
        }
      }
    }
    if (_on.isNotEmpty) {
      pills.add(TextButton(
        onPressed: () {
          _on.clear();
          _fetch();
        },
        child: Text(ur ? 'فلٹر ہٹائیں' : 'Clear filters'),
      ));
    }
    return Padding(
      padding: const EdgeInsets.only(top: 8),
      child: SizedBox(
        height: 36,
        child: ListView(scrollDirection: Axis.horizontal, padding: const EdgeInsets.symmetric(horizontal: 16), children: pills),
      ),
    );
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

  Widget _catPill(
    BuildContext context, {
    required String label,
    required bool selected,
    required Color? tint,
    IconData? icon,
    required VoidCallback onTap,
  }) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final bg = selected
        ? (isDark
            ? const Color(0xFF34D399).withValues(alpha: 0.22)
            : DisColors.slate900)
        : (isDark
            ? Colors.white.withValues(alpha: 0.07)
            : (tint != null ? tint.withValues(alpha: 0.08) : Colors.white));
    final borderColor = selected
        ? (isDark ? const Color(0xFF34D399) : DisColors.slate900)
        : (isDark
            ? Colors.white.withValues(alpha: 0.12)
            : (tint != null ? tint.withValues(alpha: 0.22) : const Color(0xFFE2E8F0)));
    final textColor = selected
        ? (isDark ? const Color(0xFF6EE7B7) : Colors.white)
        : (isDark ? Colors.white.withValues(alpha: 0.85) : DisColors.slate700);

    return Padding(
      padding: const EdgeInsetsDirectional.only(end: 8),
      child: Material(
        color: bg,
        borderRadius: BorderRadius.circular(20),
        child: InkWell(
          borderRadius: BorderRadius.circular(20),
          onTap: onTap,
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 15),
            alignment: Alignment.center,
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(20),
              border: Border.all(color: borderColor),
            ),
            child: Row(
              children: [
                Text(
                  label,
                  style: TextStyle(
                    color: textColor,
                    fontWeight: selected ? FontWeight.w700 : FontWeight.w600,
                    fontSize: 12.5,
                  ),
                ),
                if (icon != null) Icon(icon, size: 16, color: textColor),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

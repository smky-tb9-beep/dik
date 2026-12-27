import 'dart:async';
import 'package:flutter/material.dart';
import '../services/offline_cache.dart';
import 'entry_form.dart';

/// A public list with search, filters and pages. Jobs and notices both use it.
class PostsTab extends StatefulWidget {
  final bool isUr;
  final VoidCallback? onPost;

  /// Asks the server; gets q, the filters, tab and page.
  final Future<Map<String, dynamic>> Function(Map<String, String> filter) load;
  final String cacheKey;

  /// Hides posts that ended after they were saved for use without internet.
  final bool Function(Map<String, dynamic> post) stillLive;
  final Widget Function(Map<String, dynamic> post) card;

  /// (filter key, label for all, choices); null choices are the areas the server lists.
  final List<(String, String, Map<String, String>?)> drops;
  final Map<String, String> tabs;
  final String firstTab;
  final IconData icon;
  final String none, noMatch, seeAll, savedNote;
  final String? postLabel, searchHint;

  /// Loads the list again whenever it changes.
  final Listenable? refresh;

  const PostsTab({
    super.key,
    required this.isUr,
    this.onPost,
    required this.load,
    required this.cacheKey,
    required this.stillLive,
    required this.card,
    required this.drops,
    required this.tabs,
    this.firstTab = '',
    required this.icon,
    this.postLabel,
    this.searchHint,
    required this.none,
    required this.noMatch,
    required this.seeAll,
    required this.savedNote,
    this.refresh,
  });

  @override
  State<PostsTab> createState() => _PostsTabState();
}

class _PostsTabState extends State<PostsTab> {
  bool _loading = true;
  bool _offline = false;
  List<Map<String, dynamic>> _items = [];
  List<String> _areas = [];
  Map<String, dynamic> _counts = {};
  int _total = 0;
  int _request = 0;
  Timer? _typing;
  final _q = TextEditingController();
  late final Map<String, String> _filter = {'tab': widget.firstTab};

  bool get _filtered => _q.text.trim().isNotEmpty || _filter.values.any((v) => v.isNotEmpty);

  @override
  void initState() {
    super.initState();
    widget.refresh?.addListener(_load);
    _load();
  }

  @override
  void dispose() {
    widget.refresh?.removeListener(_load);
    _typing?.cancel();
    _q.dispose();
    super.dispose();
  }

  /// [more] adds the next page; otherwise the list starts again.
  Future<void> _load({bool more = false}) async {
    final mine = ++_request; // a slow older answer must not replace a newer one
    if (!more) setState(() => _loading = true);
    Map<String, dynamic>? res;
    var offline = false;
    try {
      res = await widget.load({'q': _q.text.trim(), ..._filter, 'page': more ? '${_items.length ~/ 20 + 1}' : '1'});
      if (!more && !_filtered) await OfflineCache.save(widget.cacheKey, res);
    } catch (_) {
      offline = true;
      if (!more && !_filtered) res = (await OfflineCache.load(widget.cacheKey))?.data;
    }
    if (!mounted || mine != _request) return;
    setState(() {
      _loading = false;
      _offline = offline;
      if (more && res == null) return;
      final got = (res?['items'] as List? ?? []).map((e) => Map<String, dynamic>.from(e as Map)).where((p) => !offline || widget.stillLive(p));
      final seen = {if (more) for (final j in _items) j['id']};
      _items = [if (more) ..._items, ...got.where((j) => !seen.contains(j['id']))];
      _total = offline || (more && got.isEmpty) ? _items.length : res?['total'] as int? ?? _items.length;
      _areas = (res?['areas'] as List? ?? _areas).map((e) => '$e').toList();
      _counts = Map<String, dynamic>.from(res?['counts'] as Map? ?? {});
    });
  }

  void _set(String key, String value) {
    _filter[key] = value;
    _load();
  }

  Widget _drop(String key, String all, Map<String, String> options) {
    final chosen = _filter[key] ?? '';
    final active = chosen.isNotEmpty;
    return PopupMenuButton<String>(
      tooltip: all,
      onSelected: (v) => _set(key, v),
      itemBuilder: (_) => [
        PopupMenuItem(value: '', child: Text(all)),
        for (final e in options.entries) PopupMenuItem(value: e.key, child: Text(e.value)),
      ],
      child: _pill(active ? options[chosen] ?? chosen : all, active, icon: Icons.expand_more_rounded),
    );
  }

  Widget _pill(String label, bool active, {IconData? icon}) {
    final theme = Theme.of(context);
    final fg = active ? disAccent(context) : theme.colorScheme.onSurface;
    return Container(
      constraints: const BoxConstraints(minHeight: 40),
      padding: const EdgeInsets.symmetric(horizontal: 12),
      decoration: BoxDecoration(
        color: active ? disAccent(context).withValues(alpha: 0.12) : theme.cardTheme.color ?? theme.colorScheme.surface,
        borderRadius: BorderRadius.circular(11),
        border: Border.all(color: active ? disAccent(context) : theme.colorScheme.outlineVariant),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(label, style: TextStyle(fontWeight: FontWeight.w600, fontSize: 13.5, color: fg)),
          if (icon != null) Icon(icon, size: 18, color: fg),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final theme = Theme.of(context);
    final post = FilledButton.icon(
      style: disPrimaryButton(context),
      onPressed: widget.onPost,
      icon: const Icon(Icons.add_rounded, size: 18),
      label: Text(widget.postLabel ?? ''),
    );
    Widget row(List<Widget> children) => SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          child: Row(children: [for (final c in children) Padding(padding: const EdgeInsetsDirectional.only(end: 8), child: c)]),
        );
    final empty = _offline
        ? (ur ? 'انٹرنیٹ نہیں ہے۔ دوبارہ کوشش کریں۔' : 'No internet connection. Please try again.')
        : _filtered
            ? widget.noMatch
            : widget.none;
    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 2, 16, 24),
        children: [
          if (widget.onPost != null) ...[
            Align(alignment: AlignmentDirectional.centerEnd, child: post),
            const SizedBox(height: 10),
          ],
          if (widget.searchHint != null) ...[TextField(
            controller: _q,
            maxLength: 100,
            textInputAction: TextInputAction.search,
            decoration: InputDecoration(
              hintText: widget.searchHint,
              prefixIcon: const Icon(Icons.search_rounded),
              counterText: '',
            ),
            onChanged: (_) {
              _typing?.cancel();
              _typing = Timer(const Duration(milliseconds: 450), _load);
            },
          ),
          const SizedBox(height: 10)],
          row([for (final (key, all, options) in widget.drops) _drop(key, all, options ?? {for (final a in _areas) a: a})]),
          const SizedBox(height: 8),
          row([
            for (final e in widget.tabs.entries)
              Semantics(
                button: true,
                selected: (_filter['tab'] ?? '') == e.key,
                child: InkWell(
                  borderRadius: BorderRadius.circular(11),
                  onTap: () => _set('tab', e.key),
                  child: _pill('${e.value} ${_counts[e.key.isEmpty ? 'all' : e.key] ?? ''}'.trim(), (_filter['tab'] ?? '') == e.key),
                ),
              ),
          ]),
          const SizedBox(height: 12),
          if (_offline && _items.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: Text(widget.savedNote, style: theme.textTheme.bodySmall),
            ),
          if (_loading)
            const Padding(padding: EdgeInsets.all(40), child: Center(child: CircularProgressIndicator()))
          else if (_items.isEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 36, horizontal: 16),
              child: Column(
                children: [
                  Icon(widget.icon, size: 34, color: theme.colorScheme.onSurfaceVariant),
                  const SizedBox(height: 10),
                  Text(empty, textAlign: TextAlign.center),
                  if (_filtered)
                    TextButton(
                      onPressed: () {
                        _q.clear();
                        _filter.clear();
                        _load();
                      },
                      child: Text(widget.seeAll),
                    ),
                ],
              ),
            )
          else
            for (final j in _items) Padding(padding: const EdgeInsets.only(bottom: 10), child: widget.card(j)),
          if (!_loading && _items.length < _total)
            OutlinedButton(onPressed: () => _load(more: true), child: Text(ur ? 'مزید دکھائیں' : 'Show more')),
        ],
      ),
    );
  }
}

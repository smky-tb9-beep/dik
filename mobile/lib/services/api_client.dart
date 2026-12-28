import 'dart:convert';
import 'dart:typed_data';
import 'package:http/http.dart' as http;
import '../config.dart';

class ApiException implements Exception {
  final String message;
  final int statusCode;

  /// The rest of the server's answer, such as the field at fault.
  final Map<String, dynamic> data;
  ApiException(this.message, this.statusCode, [this.data = const {}]);

  @override
  String toString() => message;
}

class DisApiClient {
  final String baseUrl;
  final http.Client _client;
  String? bearerToken;
  String lang;

  DisApiClient({
    this.baseUrl = AppConfig.apiBaseUrl,
    this.bearerToken,
    this.lang = 'en',
    http.Client? client,
  }) : _client = client ?? http.Client();

  bool get isLoggedIn => bearerToken != null && bearerToken!.isNotEmpty;

  Map<String, String> _headers({bool jsonBody = false}) {
    final h = <String, String>{
      'Accept': 'application/json',
      'Accept-Language': lang,
    };
    if (jsonBody) h['Content-Type'] = 'application/json; charset=utf-8';
    if (bearerToken != null && bearerToken!.isNotEmpty) {
      h['Authorization'] = 'Bearer $bearerToken';
    }
    return h;
  }

  /// Picture of a job. It needs [photoHeaders] while the job is not live.
  String photoUrl(String file) => '${baseUrl.replaceFirst(RegExp(r'/api/v1/?$'), '')}/photo.php?f=$file';

  Map<String, String> get photoHeaders => isLoggedIn ? {'Authorization': 'Bearer $bearerToken'} : const {};

  Uri _uri(String path, [Map<String, String>? query]) {
    final cleanBase = baseUrl.endsWith('/')
        ? baseUrl.substring(0, baseUrl.length - 1)
        : baseUrl;
    final cleanPath = path.startsWith('/') ? path : '/$path';
    return Uri.parse('$cleanBase$cleanPath').replace(queryParameters: query);
  }

  Future<dynamic> get(String path, {Map<String, String>? query}) async {
    final res = await _client
        .get(_uri(path, query), headers: _headers())
        .timeout(const Duration(seconds: 12));
    return _decode(res);
  }

  Future<dynamic> post(String path, Map<String, dynamic> body) async {
    final res = await _client
        .post(
          _uri(path),
          headers: _headers(jsonBody: true),
          body: jsonEncode(body),
        )
        .timeout(const Duration(seconds: 15));
    return _decode(res);
  }

  Future<dynamic> delete(String path, {Map<String, dynamic>? body}) => _write('DELETE', path, body);

  Future<dynamic> _write(String method, String path, Map<String, dynamic>? body) async {
    final req = http.Request(method, _uri(path));
    req.headers.addAll(_headers(jsonBody: body != null));
    if (body != null) req.body = jsonEncode(body);
    final streamed = await _client.send(req).timeout(const Duration(seconds: 12));
    final res = await http.Response.fromStream(streamed);
    return _decode(res);
  }

  dynamic _decode(http.Response res) {
    final parsed = jsonDecode(res.body);
    if (parsed is Map<String, dynamic>) {
      if (parsed['ok'] == true) return parsed['data'];
      final msg = parsed['error']?.toString() ?? 'Request failed';
      throw ApiException(msg, res.statusCode, parsed);
    }
    throw ApiException('Invalid server response', res.statusCode);
  }

  // ---- Bootstrap & Read ----

  Future<Map<String, dynamic>> bootstrap({bool includeRemote = true}) async {
    final data = await get(
      '/bootstrap.php',
      query: {'remote': includeRemote ? '1' : '0'},
    );
    return Map<String, dynamic>.from(data as Map);
  }

  Future<Map<String, dynamic>> listings({
    String? q,
    String? category,
    double? lat,
    double? lng,
    int page = 1,
    int perPage = 25,
    Set<String> filters = const {},
    String sub = '',
  }) async {
    final query = <String, String>{'page': '$page', 'per_page': '$perPage', for (final f in filters) f: '1'};
    if (sub.isNotEmpty) query['sub'] = sub;
    if (q != null && q.trim().isNotEmpty) query['q'] = q.trim();
    if (category != null && category.isNotEmpty) query['category'] = category;
    if (lat != null && lng != null) {
      query['lat'] = lat.toStringAsFixed(6);
      query['lng'] = lng.toStringAsFixed(6);
    }
    final data = await get('/listings.php', query: query);
    return Map<String, dynamic>.from(data as Map);
  }

  /// One live business, fresh from the server.
  Future<Map<String, dynamic>> listing(int id) async => Map<String, dynamic>.from(await get('/listings.php', query: {'id': '$id'}) as Map);

  /// The detail boxes of a category.
  Future<List> detailFields(String category) async => (await get('/listings.php', query: {'fields': category}) as Map)['fields'] as List;

  /// What an owner or helper edits: item, version and the detail boxes with their values.
  Future<Map<String, dynamic>> businessForm(int id) async => Map<String, dynamic>.from(await get('/listings.php', query: {'form': '$id'}) as Map);

  /// The helper's list. [filter]: tab ('' is never checked), category, area, page.
  Future<Map<String, dynamic>> toCheck(Map<String, String> filter) async {
    final tab = filter['tab'] ?? '';
    final query = {...filter, 'to_check': tab.isEmpty ? 'never' : tab}..removeWhere((k, v) => v.isEmpty || k == 'tab');
    return Map<String, dynamic>.from(await get('/listings.php', query: query) as Map);
  }

  Future<void> checkBusiness(int id, Map<String, String> fields) => post('/listings.php', {...fields, 'action': 'check', 'id': id});

  Future<void> checkLater(int id) => post('/listings.php', {'action': 'later', 'id': id});

  Future<void> recordListingClick(int businessId) async {
    try {
      await post('/listings.php', {
        'action': 'click',
        'business_id': businessId,
      });
    } catch (_) {}
  }

  /// Both price lists. `lists` must always be sent: without it the server answers as for app 1.2.
  Future<Map<String, dynamic>> rates() async => Map<String, dynamic>.from(await get('/mandi.php', query: {'lists': '1'}) as Map);

  /// One item's prices of the last 30 days, by list.
  Future<Map<String, dynamic>> rateHistory(int id) async =>
      Map<String, dynamic>.from((await get('/mandi.php', query: {'item': '$id'}) as Map)['history'] as Map);

  /// Today's entry form of 'shop' or 'whole'; for admins and helpers.
  Future<Map<String, dynamic>> ratesForm(String list) async => Map<String, dynamic>.from(await get('/mandi.php', query: {'enter': list}) as Map);

  /// Returns how many prices changed. [prices]: item id => min, max, was, sure.
  Future<int> saveRates(String date, String list, Map<String, Map<String, String>> prices) async =>
      (await post('/mandi.php', {'date': date, 'list': list, 'prices': prices}) as Map)['saved'] as int;

  /// The photo of the day's official list; without [path] the saved one is removed.
  Future<void> saveRatesPhoto(String date, String? path) async {
    if (path == null) {
      await post('/mandi.php', {'date': date, 'drop_photo': 1});
      return;
    }
    final req = http.MultipartRequest('POST', _uri('/mandi.php'));
    req.headers.addAll(_headers());
    req.fields['date'] = date;
    req.files.add(await http.MultipartFile.fromPath('photo', path));
    _decode(await http.Response.fromStream(await _client.send(req).timeout(const Duration(seconds: 60))));
  }

  /// Donors who can usually give to a patient of [group], 20 to a page, without numbers. `page` must always be sent: without
  /// it the server answers as for app 1.2 and opens up to 20 numbers.
  Future<Map<String, dynamic>> donors({String group = '', String area = '', int page = 1}) async {
    final data = await get('/donors.php', query: {'page': '$page', 'blood_group': group, 'area': area}..removeWhere((_, v) => v.isEmpty));
    return Map<String, dynamic>.from(data as Map);
  }

  /// Phone, WhatsApp and best time of one donor. The server allows 20 donors a day.
  Future<Map<String, dynamic>> openDonor(int id) async =>
      Map<String, dynamic>.from((await donorAction('open', {'id': id}))['number'] as Map);

  /// 'save', 'confirm', 'gave', 'open', 'report' or 'report_caller'.
  Future<Map<String, dynamic>> donorAction(String action, [Map<String, dynamic> fields = const {}]) async =>
      Map<String, dynamic>.from(await post('/donors.php', {...fields, 'action': action}) as Map);

  /// Open blood requests, soonest needed first.
  Future<Map<String, dynamic>> blood() async => Map<String, dynamic>.from(await get('/blood.php') as Map);

  /// One open request; throws a 404 when it has ended.
  Future<Map<String, dynamic>> bloodRequest(int id) async =>
      Map<String, dynamic>.from((await get('/blood.php', query: {'id': '$id'}) as Map)['request'] as Map);

  /// 'create', 'resend', 'found', 'extend' or 'remove'.
  Future<void> bloodAction(String action, Map<String, dynamic> fields) => post('/blood.php', {...fields, 'action': action});

  /// Live jobs, 20 to a page. [filter]: q, type, area, time, tab, page; empty ones are left out.
  Future<Map<String, dynamic>> jobs([Map<String, String> filter = const {}]) async {
    final data = await get('/jobs.php', query: {'limit': '20', ...filter}..removeWhere((_, v) => v.isEmpty));
    return Map<String, dynamic>.from(data as Map);
  }

  /// Live notices, 20 to a page. [filter]: q, type, area, tab, page; tab 'important' is what the popup shows.
  Future<Map<String, dynamic>> notices([Map<String, String> filter = const {}]) async {
    final data = await get('/notices.php', query: {'limit': '20', ...filter}..removeWhere((_, v) => v.isEmpty));
    return Map<String, dynamic>.from(data as Map);
  }

  /// One live notice, fresh from the server.
  Future<Map<String, dynamic>> notice(int id) async => Map<String, dynamic>.from((await get('/notices.php', query: {'id': '$id'}) as Map)['notice'] as Map);

  /// One month ('2027-02') with Islamic dates, holidays, events and the coming days.
  Future<Map<String, dynamic>> calendar(String month) async => Map<String, dynamic>.from(await get('/calendar.php', query: {'m': month}) as Map);

  /// Sehri and iftar for every fiqh.
  Future<Map<String, dynamic>> ramadan() async => Map<String, dynamic>.from(await get('/calendar.php', query: {'ramadan': '1'}) as Map);

  // ---- Auth & Account ----

  Future<Map<String, dynamic>> login(String email, String password) async {
    final data = await post('/auth.php', {
      'action': 'login',
      'email': email,
      'password': password,
      'device_name': 'Apna Dera app',
    });
    final m = Map<String, dynamic>.from(data as Map);
    bearerToken = m['token']?.toString();
    return m;
  }

  Future<Map<String, dynamic>> register({
    required String name,
    required String email,
    required String password,
    required String area,
    required String phone,
    required Set<String> uses,
  }) async {
    final data = await post('/auth.php', {
      'action': 'register',
      'name': name,
      'email': email,
      'password': password,
      'area': area,
      'phone': phone,
      'uses': uses.toList(),
      'device_name': 'Apna Dera app',
    });
    final m = Map<String, dynamic>.from(data as Map);
    bearerToken = m['token']?.toString();
    return m;
  }

  Future<void> updateProfile(Map<String, String> v) => post('/auth.php', {
        'action': 'update',
        ...v,
        'uses': (v['uses'] ?? '').split(','),
      });

  Future<void> logout() async {
    try {
      await post('/auth.php', {'action': 'logout'});
    } catch (_) {}
    bearerToken = null;
  }

  /// Throws [ApiException] when the password is wrong; the login is kept then.
  Future<void> deleteAccount(String password) async {
    await post('/auth.php', {'action': 'delete', 'password': password});
    bearerToken = null;
  }

  Future<void> forgotPassword(String email) async {
    await post('/auth.php', {'action': 'forgot', 'email': email});
  }

  Future<Map<String, dynamic>> me() async {
    final data = await get('/auth.php');
    return Map<String, dynamic>.from(data as Map);
  }

  // ---- Submissions, Claims, Suggestions, Community Writes ----

  /// Sends a new advertisement, corrects the waiting or rejected one with [id], or posts the closed one [copyOf] again.
  /// [page] is 'jobs' or 'notices'.
  Future<void> sendPost(String page, Map<String, String> fields, {int? id, int? copyOf, List<String> photoPaths = const []}) async {
    final req = http.MultipartRequest('POST', _uri('/$page.php'));
    req.headers.addAll(_headers());
    req.fields.addAll({
      ...fields,
      'action': id == null ? 'create' : 'resend',
      if (id != null) 'id': '$id',
      if (copyOf != null) 'copy_of': '$copyOf',
    });
    for (final p in photoPaths) {
      req.files.add(await http.MultipartFile.fromPath('photos[]', p));
    }
    final streamed = await _client.send(req).timeout(const Duration(seconds: 90)); // three pictures on a slow line
    _decode(await http.Response.fromStream(streamed));
  }

  Future<void> fillJob(int id) => post('/jobs.php', {'action': 'fill', 'id': id});

  Future<void> extendJob(int id, String until) => post('/jobs.php', {'action': 'extend', 'id': id, 'expires_at': until});

  /// Sends a new business, or with [id] corrects one that is waiting or not accepted.
  Future<void> sendBusiness(Map<String, String> fields, {int? id, String? photoPath}) async {
    final req = http.MultipartRequest(
      'POST',
      _uri('/listings.php', {'action': id == null ? 'create' : 'resend'}),
    );
    req.headers.addAll(_headers());
    req.fields.addAll(fields);
    if (id != null) req.fields['id'] = '$id';
    if (photoPath != null && photoPath.isNotEmpty) {
      req.files.add(await http.MultipartFile.fromPath('proof', photoPath));
    }
    final streamed = await _client.send(req).timeout(const Duration(seconds: 25));
    _decode(await http.Response.fromStream(streamed));
  }

  /// Contact details of a live business, saved at once.
  Future<void> updateBusiness(int id, Map<String, String> fields) =>
      post('/listings.php', {...fields, 'action': 'update', 'id': id});

  Future<void> suggestEdit({
    required int businessId,
    String? phone,
    String? hours,
    String? address,
    String? note,
    bool closed = false,
  }) async {
    await post('/listings.php', {
      'action': 'suggest',
      'business_id': businessId,
      if (phone != null && phone.isNotEmpty) 'phone': phone,
      if (hours != null && hours.isNotEmpty) 'hours': hours,
      if (address != null && address.isNotEmpty) 'address': address,
      if (note != null && note.isNotEmpty) 'note': note,
      if (closed) 'closed': 1,
    });
  }

  Future<void> claimBusiness(int businessId, String note) async {
    await post('/listings.php', {
      'action': 'claim',
      'business_id': businessId,
      'note': note,
    });
  }

  Future<void> deleteDonor() async {
    await delete('/donors.php');
  }

  Future<void> solveNotice(int id) => post('/notices.php', {'action': 'solve', 'id': id});

  /// [key] is 'ends_at' or 'expires_at', whichever the notice ends by.
  Future<void> extendNotice(int id, String key, String until) => post('/notices.php', {'action': 'extend', 'id': id, key: until});

  /// [page] is 'jobs', 'notices' or 'blood'.
  Future<void> removePost(String page, int id) => page == 'blood' ? bloodAction('remove', {'id': id}) : delete('/$page.php', body: {'id': id});

  // ---- Ask DIS & Voice ----

  Future<Map<String, dynamic>> ask(
    String q, {
    double? lat,
    double? lng,
    List<Map<String, String>> history = const [],
    String? module,
  }) async {
    final body = <String, dynamic>{'q': q, 'history': history, 'module': ?module};
    if (lat != null && lng != null) {
      body['lat'] = lat;
      body['lng'] = lng;
    }
    final data = await post('/ask.php', body);
    return Map<String, dynamic>.from(data as Map);
  }

  Future<void> askFeedback({
    required String q,
    required String intent,
    required String source,
    required int reward,
  }) async {
    try {
      await post('/ask.php', {
        'action': 'feedback',
        'q': q,
        'intent': intent,
        'source': source,
        'reward': reward,
      });
    } catch (_) {}
  }

  Future<String> transcribeAudio(String filePath) async {
    final req = http.MultipartRequest(
      'POST',
      _uri('/voice.php', {'action': 'transcribe'}),
    );
    req.headers.addAll(_headers());
    req.files.add(await http.MultipartFile.fromPath('audio', filePath));
    final streamed = await req.send().timeout(const Duration(seconds: 25));
    final res = await http.Response.fromStream(streamed);
    final data = Map<String, dynamic>.from(_decode(res) as Map);
    return data['text']?.toString() ?? '';
  }

  Future<Uint8List> speakBytes(String text) async {
    final res = await _client
        .post(
          _uri('/voice.php', {'action': 'speak'}),
          headers: _headers(jsonBody: true),
          body: jsonEncode({'text': text}),
        )
        .timeout(const Duration(seconds: 20));
    if (res.statusCode != 200) {
      throw ApiException('Voice playback unavailable', res.statusCode);
    }
    return res.bodyBytes;
  }
}

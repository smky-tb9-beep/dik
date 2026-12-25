import 'dart:convert';
import 'dart:typed_data';
import 'package:http/http.dart' as http;
import '../config.dart';

class ApiException implements Exception {
  final String message;
  final int statusCode;
  ApiException(this.message, this.statusCode);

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

  Future<dynamic> delete(String path, {Map<String, dynamic>? body}) async {
    final req = http.Request('DELETE', _uri(path));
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
      throw ApiException(msg, res.statusCode);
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
  }) async {
    final query = <String, String>{'page': '$page', 'per_page': '$perPage'};
    if (q != null && q.trim().isNotEmpty) query['q'] = q.trim();
    if (category != null && category.isNotEmpty) query['category'] = category;
    if (lat != null && lng != null) {
      query['lat'] = lat.toStringAsFixed(6);
      query['lng'] = lng.toStringAsFixed(6);
    }
    final data = await get('/listings.php', query: query);
    return Map<String, dynamic>.from(data as Map);
  }

  Future<void> recordListingClick(int businessId) async {
    try {
      await post('/listings.php', {
        'action': 'click',
        'business_id': businessId,
      });
    } catch (_) {}
  }

  Future<Map<String, dynamic>> mandi() async {
    final data = await get('/mandi.php');
    return Map<String, dynamic>.from(data as Map);
  }

  Future<Map<String, dynamic>> donors({
    String? bloodGroup,
    String? area,
  }) async {
    final query = <String, String>{};
    if (bloodGroup != null && bloodGroup.isNotEmpty) {
      query['blood_group'] = bloodGroup;
    }
    if (area != null && area.trim().isNotEmpty) query['area'] = area.trim();
    final data = await get(
      '/donors.php',
      query: query.isEmpty ? null : query,
    );
    return Map<String, dynamic>.from(data as Map);
  }

  Future<Map<String, dynamic>> jobs({int limit = 50}) async {
    final data = await get('/jobs.php', query: {'limit': '$limit'});
    return Map<String, dynamic>.from(data as Map);
  }

  Future<Map<String, dynamic>> notices({int limit = 30}) async {
    final data = await get('/notices.php', query: {'limit': '$limit'});
    return Map<String, dynamic>.from(data as Map);
  }

  // ---- Auth & Account ----

  Future<Map<String, dynamic>> login(String email, String password) async {
    final data = await post('/auth.php', {
      'action': 'login',
      'email': email,
      'password': password,
      'device_name': 'DIS Flutter App',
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
  }) async {
    final data = await post('/auth.php', {
      'action': 'register',
      'name': name,
      'email': email,
      'password': password,
      'area': area,
      'device_name': 'DIS Flutter App',
    });
    final m = Map<String, dynamic>.from(data as Map);
    bearerToken = m['token']?.toString();
    return m;
  }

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

  Future<Map<String, dynamic>> submitBusiness({
    required String name,
    required String category,
    required String area,
    required String phone,
    required String proofImagePath,
    String? address,
    String? hours,
    String? description,
  }) async {
    final req = http.MultipartRequest(
      'POST',
      _uri('/listings.php', {'action': 'create'}),
    );
    req.headers.addAll(_headers());
    req.fields['name'] = name;
    req.fields['category'] = category;
    req.fields['area'] = area;
    req.fields['phone'] = phone;
    if (address != null && address.isNotEmpty) req.fields['address'] = address;
    if (hours != null && hours.isNotEmpty) req.fields['hours'] = hours;
    if (description != null && description.isNotEmpty) {
      req.fields['description'] = description;
    }
    req.files.add(await http.MultipartFile.fromPath('proof', proofImagePath));
    final streamed = await req.send().timeout(const Duration(seconds: 25));
    final res = await http.Response.fromStream(streamed);
    return Map<String, dynamic>.from(_decode(res) as Map);
  }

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

  Future<Map<String, dynamic>> saveDonor({
    required String bloodGroup,
    required String area,
    required String phone,
    required bool available,
    String? lastDonated,
  }) async {
    final data = await post('/donors.php', {
      'blood_group': bloodGroup,
      'area': area,
      'phone': phone,
      'available': available ? 1 : 0,
      if (lastDonated != null && lastDonated.isNotEmpty)
        'last_donated': lastDonated,
    });
    return Map<String, dynamic>.from(data as Map);
  }

  Future<void> deleteDonor() async {
    await delete('/donors.php');
  }

  Future<void> createJob({
    required String title,
    required String employer,
    required String area,
    required String description,
    required String contact,
    required String expiresAt,
  }) async {
    await post('/jobs.php', {
      'title': title,
      'employer': employer,
      'area': area,
      'description': description,
      'contact': contact,
      'expires_at': expiresAt,
    });
  }

  Future<void> createNotice({
    required String title,
    required String body,
    required String expiresAt,
  }) async {
    await post('/notices.php', {
      'title': title,
      'body': body,
      'expires_at': expiresAt,
    });
  }

  // ---- Ask DIS & Voice ----

  Future<Map<String, dynamic>> ask(
    String q, {
    double? lat,
    double? lng,
    List<Map<String, String>> history = const [],
  }) async {
    final body = <String, dynamic>{'q': q, 'history': history};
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

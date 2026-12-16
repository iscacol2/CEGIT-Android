package com.cegit.futurista

import android.content.ContentValues
import android.content.Context
import android.database.sqlite.SQLiteDatabase
import android.database.sqlite.SQLiteOpenHelper
import org.json.JSONArray
import org.json.JSONObject
import java.security.MessageDigest
import java.security.SecureRandom
import javax.crypto.SecretKeyFactory
import javax.crypto.spec.PBEKeySpec

class Database(context: Context) : SQLiteOpenHelper(context, "cegit_futurista.db", null, 1) {
    override fun onCreate(db: SQLiteDatabase) {
        db.execSQL("CREATE TABLE configuracion_sistema(id INTEGER PRIMARY KEY CHECK(id=1), nombre_entidad TEXT NOT NULL, subtitulo TEXT NOT NULL, ubicacion TEXT NOT NULL, moneda_simbolo TEXT NOT NULL, simbolo_secundario TEXT NOT NULL, tasa_cambio REAL NOT NULL, tema_color TEXT NOT NULL, modo_oscuro INTEGER NOT NULL)")
        db.execSQL("INSERT INTO configuracion_sistema VALUES(1,'CEGIT Futurista','Control financiero personal','Modo local sin conexión','$','Bs.',1.0,'cyan',1)")
        db.execSQL("CREATE TABLE usuarios(id INTEGER PRIMARY KEY AUTOINCREMENT, usuario TEXT UNIQUE NOT NULL, nombre_visible TEXT NOT NULL, clave_hash TEXT NOT NULL, rol TEXT NOT NULL DEFAULT 'admin')")
        db.execSQL("CREATE TABLE categorias(id INTEGER PRIMARY KEY AUTOINCREMENT, nombre TEXT NOT NULL)")
        db.execSQL("CREATE TABLE cuentas(id INTEGER PRIMARY KEY AUTOINCREMENT, nombre TEXT NOT NULL, tipo TEXT NOT NULL DEFAULT 'ambos', saldo_inicial REAL NOT NULL DEFAULT 0, mostrar_en_tablero INTEGER NOT NULL DEFAULT 1)")
        db.execSQL("CREATE TABLE personas(id INTEGER PRIMARY KEY AUTOINCREMENT, nombre TEXT NOT NULL, identificacion TEXT DEFAULT '', rol TEXT DEFAULT 'General')")
        db.execSQL("CREATE TABLE movimientos(id INTEGER PRIMARY KEY AUTOINCREMENT, categoria_id INTEGER NOT NULL, cuenta_id INTEGER NOT NULL, persona_id INTEGER, fecha TEXT NOT NULL, tipo TEXT NOT NULL, monto REAL NOT NULL, tasa_registro REAL, monto_bs_registro REAL, notas TEXT DEFAULT '', creado_en TEXT DEFAULT CURRENT_TIMESTAMP)")
        val salt = ByteArray(16).also { SecureRandom().nextBytes(it) }
        val hash = hashPassword("admin", salt)
        val cv = ContentValues().apply { put("usuario", "admin"); put("nombre_visible", "Administrador"); put("clave_hash", salt.joinToString("") { b -> "%02x".format(b) } + ":" + hash); put("rol", "admin") }
        db.insert("usuarios", null, cv)
    }
    override fun onUpgrade(db: SQLiteDatabase, oldVersion: Int, newVersion: Int) {}

    companion object {
        fun hashPassword(password: String, salt: ByteArray): String {
            val spec = PBEKeySpec(password.toCharArray(), salt, 120000, 256)
            val bytes = SecretKeyFactory.getInstance("PBKDF2WithHmacSHA1").generateSecret(spec).encoded
            return bytes.joinToString("") { "%02x".format(it) }
        }
        fun verify(password: String, stored: String): Boolean {
            return try {
                val p = stored.split(":"); if (p.size != 2) return false
                val salt = p[0].chunked(2).map { it.toInt(16).toByte() }.toByteArray()
                MessageDigest.isEqual(hashPassword(password, salt).toByteArray(), p[1].toByteArray())
            } catch (_: Exception) { false }
        }
    }

    fun rows(table: String): JSONArray {
        val allowed = setOf("configuracion_sistema", "usuarios", "categorias", "cuentas", "personas", "movimientos")
        require(table in allowed)
        val out = JSONArray(); val query = if (table == "usuarios") "SELECT id,usuario,nombre_visible,rol FROM usuarios ORDER BY id DESC" else "SELECT * FROM $table ORDER BY ${if (table == "configuracion_sistema") "id" else "id DESC"}"; readableDatabase.rawQuery(query, null).use { c ->
            while (c.moveToNext()) { val o = JSONObject(); for (i in 0 until c.columnCount) { if (c.isNull(i)) o.put(c.getColumnName(i), JSONObject.NULL) else when (c.getType(i)) { 1 -> o.put(c.getColumnName(i), c.getLong(i)); 2 -> o.put(c.getColumnName(i), c.getDouble(i)); else -> o.put(c.getColumnName(i), c.getString(i)) } }; out.put(o) }
        }; return out
    }

    fun save(table: String, data: JSONObject): Long {
        val allowed = setOf("categorias", "cuentas", "personas", "movimientos")
        require(table in allowed)
        val values = ContentValues()
        val fields = when(table) {
            "categorias" -> listOf("nombre")
            "cuentas" -> listOf("nombre", "tipo", "saldo_inicial", "mostrar_en_tablero")
            "personas" -> listOf("nombre", "identificacion", "rol")
            else -> listOf("categoria_id", "cuenta_id", "persona_id", "fecha", "tipo", "monto", "tasa_registro", "monto_bs_registro", "notas")
        }
        for (f in fields) if (data.has(f) && !data.isNull(f)) {
            when (f) { "categoria_id", "cuenta_id", "persona_id", "mostrar_en_tablero" -> values.put(f, data.getLong(f)); "saldo_inicial", "monto", "tasa_registro", "monto_bs_registro" -> values.put(f, data.getDouble(f)); else -> values.put(f, data.getString(f)) }
        } else if (f == "persona_id" || f == "tasa_registro" || f == "monto_bs_registro") values.putNull(f)
        val id = data.optLong("id", 0)
        return if (id > 0) { writableDatabase.update(table, values, "id=?", arrayOf(id.toString())); id } else writableDatabase.insertOrThrow(table, null, values)
    }

    fun delete(table: String, id: Long): Int {
        require(table in setOf("categorias", "cuentas", "personas", "movimientos"))
        if (table == "cuentas" || table == "categorias") {
            val col = if (table == "cuentas") "cuenta_id" else "categoria_id"
            readableDatabase.rawQuery("SELECT COUNT(*) FROM movimientos WHERE $col=?", arrayOf(id.toString())).use { c -> if (c.moveToFirst() && c.getInt(0) > 0) return 0 }
        }
        return writableDatabase.delete(table, "id=?", arrayOf(id.toString()))
    }

    fun updateConfig(data: JSONObject): Boolean {
        val v = ContentValues()
        listOf("nombre_entidad", "subtitulo", "ubicacion", "moneda_simbolo", "simbolo_secundario", "tema_color").forEach { if (data.has(it)) v.put(it, data.optString(it)) }
        if (data.has("tasa_cambio")) v.put("tasa_cambio", data.optDouble("tasa_cambio", 1.0))
        if (data.has("modo_oscuro")) v.put("modo_oscuro", data.optInt("modo_oscuro", 1))
        return writableDatabase.update("configuracion_sistema", v, "id=1", null) > 0
    }

    fun login(user: String, pass: String): Boolean {
        readableDatabase.rawQuery("SELECT clave_hash FROM usuarios WHERE usuario=? LIMIT 1", arrayOf(user)).use { c -> return c.moveToFirst() && verify(pass, c.getString(0)) }
    }

    fun changePassword(user: String, old: String, next: String): Boolean {
        if (next.length < 6 || !login(user, old)) return false
        val salt = ByteArray(16).also { SecureRandom().nextBytes(it) }
        val stored = salt.joinToString("") { "%02x".format(it) } + ":" + hashPassword(next, salt)
        val v = ContentValues().apply { put("clave_hash", stored) }
        return writableDatabase.update("usuarios", v, "usuario=?", arrayOf(user)) > 0
    }

    fun addUser(user: String, name: String, pass: String): Boolean {
        if (user.isBlank() || name.isBlank() || pass.length < 6) return false
        val salt = ByteArray(16).also { SecureRandom().nextBytes(it) }
        val v = ContentValues().apply { put("usuario", user); put("nombre_visible", name); put("clave_hash", salt.joinToString("") { b -> "%02x".format(b) } + ":" + hashPassword(pass, salt)); put("rol", "admin") }
        return try { writableDatabase.insertOrThrow("usuarios", null, v) > 0 } catch (_: Exception) { false }
    }

    fun backup(): JSONObject {
        val o = JSONObject(); listOf("configuracion_sistema", "categorias", "cuentas", "personas", "movimientos").forEach { o.put(it, rows(it)) }
        val users = JSONArray()
        readableDatabase.rawQuery("SELECT * FROM usuarios ORDER BY id", null).use { c -> while (c.moveToNext()) { val u = JSONObject(); for (i in 0 until c.columnCount) if (!c.isNull(i)) u.put(c.getColumnName(i), c.getString(i)); users.put(u) } }
        o.put("usuarios", users); o.put("format", "cegit-backup-v1"); return o
    }

    fun persistAutoBackup(context: Context) {
        try { context.openFileOutput("cegit_auto_backup.json", Context.MODE_PRIVATE).use { it.write(backup().toString().toByteArray(Charsets.UTF_8)) } } catch (_: Exception) {}
    }

    fun restore(o: JSONObject): Boolean {
        if (o.optString("format") != "cegit-backup-v1") return false
        val db = writableDatabase
        db.beginTransaction()
        try {
            listOf("movimientos", "personas", "cuentas", "categorias", "usuarios").forEach { db.delete(it, null, null) }
            val tables = listOf("usuarios", "categorias", "cuentas", "personas", "movimientos")
            for (table in tables) {
                val arr = o.optJSONArray(table) ?: JSONArray()
                for (i in 0 until arr.length()) {
                    val item = arr.getJSONObject(i); val cv = ContentValues()
                    val cols = when(table) { "usuarios" -> listOf("id","usuario","nombre_visible","clave_hash","rol"); "categorias" -> listOf("id","nombre"); "cuentas" -> listOf("id","nombre","tipo","saldo_inicial","mostrar_en_tablero"); "personas" -> listOf("id","nombre","identificacion","rol"); else -> listOf("id","categoria_id","cuenta_id","persona_id","fecha","tipo","monto","tasa_registro","monto_bs_registro","notas","creado_en") }
                    cols.forEach { k -> if (item.has(k) && !item.isNull(k)) { when(k) { "id","categoria_id","cuenta_id","persona_id","mostrar_en_tablero" -> cv.put(k,item.getLong(k)); "saldo_inicial","monto","tasa_registro","monto_bs_registro" -> cv.put(k,item.getDouble(k)); else -> cv.put(k,item.getString(k)) } } else if (k == "persona_id" || k == "tasa_registro" || k == "monto_bs_registro") cv.putNull(k) }
                    db.insertOrThrow(table, null, cv)
                }
            }
            val cfg = o.optJSONArray("configuracion_sistema")
            if (cfg != null && cfg.length() > 0) updateConfig(cfg.getJSONObject(0))
            db.setTransactionSuccessful(); return true
        } catch (_: Exception) { return false } finally { db.endTransaction() }
    }
}

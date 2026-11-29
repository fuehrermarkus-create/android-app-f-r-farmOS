package at.hof.farmos.ui

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.CalendarMonth
import androidx.compose.material.icons.filled.TaskAlt
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Checkbox
import androidx.compose.material3.FilterChip
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.ListItem
import androidx.compose.material3.ListItemDefaults
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextDecoration
import androidx.compose.ui.unit.dp
import at.hof.farmos.data.db.TermEntity
import at.hof.farmos.data.db.TodoEntity
import java.time.LocalDate
import java.time.format.DateTimeFormatter

private val TAG_MONAT = DateTimeFormatter.ofPattern("dd.MM.yyyy")

private fun dueText(due: String?): String? =
    due?.let { runCatching { LocalDate.parse(it).format(TAG_MONAT) }.getOrNull() }

private fun overdue(t: TodoEntity): Boolean =
    !t.done && t.due != null && runCatching { LocalDate.parse(t.due).isBefore(LocalDate.now()) }.getOrDefault(false)

/**
 * To-Do-Liste: offene Aufgaben zum Abhaken, darunter die zuletzt erledigten.
 * Antippen öffnet die Bearbeitung.
 */
@OptIn(ExperimentalLayoutApi::class)
@Composable
fun TodoList(vm: MainViewModel, modifier: Modifier = Modifier, onEdit: (TodoEntity) -> Unit) {
    val todos by vm.todos.collectAsState()
    var nurMeine by rememberSaveable { mutableStateOf(false) }
    var zeigeErledigt by rememberSaveable { mutableStateOf(false) }
    val me = vm.myUserId

    val offen = todos.filter { !it.done && (!nurMeine || it.ownerId == me) }
    val erledigt = todos.filter { it.done && (!nurMeine || it.ownerId == me) }.sortedByDescending { it.timestamp }.take(30)
    val meine = todos.count { !it.done && me.isNotBlank() && it.ownerId == me }

    Column(modifier.fillMaxSize()) {
        FlowRow(Modifier.padding(horizontal = 12.dp, vertical = 6.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            FilterChip(selected = !nurMeine, onClick = { nurMeine = false },
                label = { Text("Alle offenen (${todos.count { !it.done }})") })
            if (me.isNotBlank()) {
                FilterChip(selected = nurMeine, onClick = { nurMeine = true }, label = { Text("Mir zugeteilt ($meine)") })
            }
        }
        if (todos.isEmpty()) {
            EmptyHint(
                "Noch keine To-Dos.\nUnten rechts „Neues To-Do“: kurz beschreiben, was zu tun ist, " +
                    "optional wer und bis wann. Abhaken mit dem Kästchen.\n\nDieselbe Liste gibt es im Browser unter „To-Do“.",
                Icons.Default.TaskAlt,
            )
            return@Column
        }
        LazyColumn(Modifier.fillMaxSize()) {
            if (offen.isEmpty()) {
                item {
                    Text("Nichts offen – alles erledigt ✓", Modifier.padding(16.dp),
                        style = MaterialTheme.typography.bodyLarge, color = MaterialTheme.colorScheme.primary)
                }
            }
            items(offen, key = { it.id }) { t -> TodoRow(t, vm, onEdit) }
            if (erledigt.isNotEmpty()) {
                item {
                    TextButton(onClick = { zeigeErledigt = !zeigeErledigt }, modifier = Modifier.padding(start = 4.dp, top = 8.dp)) {
                        Text((if (zeigeErledigt) "▾ " else "▸ ") + "Erledigt (${erledigt.size})")
                    }
                }
                if (zeigeErledigt) items(erledigt, key = { "d" + it.id }) { t -> TodoRow(t, vm, onEdit) }
            }
            item { androidx.compose.foundation.layout.Spacer(Modifier.padding(bottom = 88.dp)) }
        }
    }
}

@Composable
private fun TodoRow(t: TodoEntity, vm: MainViewModel, onEdit: (TodoEntity) -> Unit) {
    val spaet = overdue(t)
    ListItem(
        modifier = Modifier.clickable { onEdit(t) },
        colors = if (spaet) ListItemDefaults.colors(containerColor = MaterialTheme.colorScheme.errorContainer.copy(alpha = 0.35f))
        else ListItemDefaults.colors(),
        leadingContent = {
            Checkbox(checked = t.done, onCheckedChange = { vm.setTodoDone(t.id, it) })
        },
        headlineContent = {
            Text(
                t.text,
                fontWeight = if (t.done) FontWeight.Normal else FontWeight.SemiBold,
                textDecoration = if (t.done) TextDecoration.LineThrough else null,
                color = if (t.done) MaterialTheme.colorScheme.onSurfaceVariant else MaterialTheme.colorScheme.onSurface,
            )
        },
        supportingContent = {
            val teile = listOfNotNull(
                t.ownerName?.let { "👤 $it" },
                dueText(t.due)?.takeIf { !t.done }?.let { "📅 bis $it" + if (spaet) " – überfällig" else "" },
                if (t.done) "erledigt " + java.time.Instant.ofEpochSecond(t.timestamp)
                    .atZone(java.time.ZoneId.systemDefault()).toLocalDate().format(TAG_MONAT) else null,
                t.notes,
                if (t.pending) "⏳ offen" else null,
            )
            if (teile.isNotEmpty()) {
                Text(teile.joinToString(" · "), color = if (spaet) MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.onSurfaceVariant)
            }
        },
    )
    HorizontalDivider()
}

/**
 * Neues To-Do anlegen oder vorhandenes ändern / löschen.
 */
@OptIn(ExperimentalLayoutApi::class)
@Composable
fun TodoDialog(
    initial: TodoEntity?,
    users: List<TermEntity>,
    onSave: (text: String, ownerId: String?, ownerName: String?, due: String?, notes: String?) -> Unit,
    onDelete: (() -> Unit)?,
    onDismiss: () -> Unit,
) {
    var text by rememberSaveable { mutableStateOf(initial?.text.orEmpty()) }
    var ownerId by rememberSaveable { mutableStateOf(initial?.ownerId) }
    var ownerName by rememberSaveable { mutableStateOf(initial?.ownerName) }
    var due by rememberSaveable { mutableStateOf(initial?.due) }
    var notes by rememberSaveable { mutableStateOf(initial?.notes.orEmpty()) }
    var pickDate by remember { mutableStateOf(false) }
    var confirmDelete by remember { mutableStateOf(false) }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(if (initial == null) "Neues To-Do" else "To-Do bearbeiten") },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                OutlinedTextField(
                    value = text, onValueChange = { text = it },
                    label = { Text("Was ist zu tun?") },
                    placeholder = { Text("z. B. Weidezaun reparieren") },
                    modifier = Modifier.fillMaxWidth(),
                )
                Text("Wer? (optional)", style = MaterialTheme.typography.labelLarge)
                FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    FilterChip(selected = ownerId == null && ownerName == null,
                        onClick = { ownerId = null; ownerName = null }, label = { Text("niemand") })
                    users.sortedBy { it.name.lowercase() }.forEach { u ->
                        FilterChip(selected = ownerId == u.id, onClick = { ownerId = u.id; ownerName = u.name },
                            label = { Text(u.name) })
                    }
                    // Name ohne Benutzerkonto (z. B. im Browser eingetragen)
                    if (ownerId == null && ownerName != null) {
                        FilterChip(selected = true, onClick = {}, label = { Text(ownerName!!) })
                    }
                }
                Text("Bis wann? (optional)", style = MaterialTheme.typography.labelLarge)
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedButton(onClick = { pickDate = true }) {
                        Icon(Icons.Default.CalendarMonth, null)
                        Text("  " + (dueText(due) ?: "Datum wählen"))
                    }
                    if (due != null) TextButton(onClick = { due = null }) { Text("kein Termin") }
                }
                OutlinedTextField(
                    value = notes, onValueChange = { notes = it },
                    label = { Text("Notiz (optional)") }, modifier = Modifier.fillMaxWidth(),
                )
                if (onDelete != null) {
                    TextButton(onClick = { confirmDelete = true }) {
                        Text("To-Do löschen", color = MaterialTheme.colorScheme.error)
                    }
                }
            }
        },
        confirmButton = {
            TextButton(enabled = text.isNotBlank(), onClick = {
                onSave(text, ownerId, ownerName, due, notes.ifBlank { null })
                onDismiss()
            }) { Text("Speichern") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Abbrechen") } },
    )

    if (pickDate) {
        DateDialog(initial = due?.let { runCatching { LocalDate.parse(it) }.getOrNull() },
            onPick = { due = it.toString() }, onDismiss = { pickDate = false })
    }
    if (confirmDelete && onDelete != null) {
        AlertDialog(
            onDismissRequest = { confirmDelete = false },
            title = { Text("To-Do löschen?") },
            text = { Text("„$text“ wird auch in farmOS gelöscht. Zum Abschließen lieber abhaken.") },
            confirmButton = { TextButton(onClick = { onDelete(); confirmDelete = false; onDismiss() }) { Text("Löschen") } },
            dismissButton = { TextButton(onClick = { confirmDelete = false }) { Text("Abbrechen") } },
        )
    }
}

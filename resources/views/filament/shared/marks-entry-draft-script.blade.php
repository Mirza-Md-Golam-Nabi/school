{{--
    Browser-side draft of the Enter Marks and Attendance Totals pages (admin +
    teacher), so marks typed but not yet saved survive a power cut, a closed
    tab or a stray Back press.

    Every box carrying `data-draft-field="marks.{id}.mcq_marks"` (or
    `attendanceMarks.{id}`, or `combinedMarks.{exam id}.{id}.written_marks` for a
    Tutorial column, or `presentDays.{id}` / `workingDays` on Attendance Totals)
    is copied to localStorage on each keystroke - only
    the boxes that differ from the last saved (server) values. On the next visit
    a still-different draft is offered back through a banner; it is never filled
    in silently. A `marks-saved` event from the page (Save Marks / Excel upload)
    clears the draft - only the boxes named in its `fields` (e.g. ['presentDays'])
    when the page saves part of its boxes. Drafts older than 7 days are dropped.

    Leaving the page with unsaved boxes asks first: the browser's own prompt for
    Back / refresh / closing the tab, a Bengali confirm for the page's Back link.
--}}
<script>
    (function () {
        if (window.marksEntryDraft) {
            return;
        }

        var prefix = 'marks-entry-draft:';
        var maxAgeMs = 7 * 24 * 60 * 60 * 1000;

        function readStorage(key) {
            try {
                var draft = JSON.parse(window.localStorage.getItem(key) || 'null');

                return draft && typeof draft === 'object' && draft.entries ? draft : null;
            } catch (error) {
                return null;
            }
        }

        function writeStorage(key, entries) {
            try {
                if (Object.keys(entries).length === 0) {
                    window.localStorage.removeItem(key);

                    return;
                }

                window.localStorage.setItem(key, JSON.stringify({ savedAt: Date.now(), entries: entries }));
            } catch (error) {
                // Storage full or blocked (private mode) - the page still works, just without a draft.
            }
        }

        function purgeOldDrafts() {
            try {
                for (var index = window.localStorage.length - 1; index >= 0; index--) {
                    var key = window.localStorage.key(index);

                    if (key && key.indexOf(prefix) === 0) {
                        var draft = readStorage(key);

                        if (! draft || ! draft.savedAt || Date.now() - draft.savedAt > maxAgeMs) {
                            window.localStorage.removeItem(key);
                        }
                    }
                }
            } catch (error) {
                //
            }
        }

        window.marksEntryDraft = function (storageKey) {
            return {
                storageKey: prefix + storageKey,
                baseline: {},
                pending: null,
                pendingCount: 0,
                pendingSavedAt: '',
                unsavedCount: 0,
                unsavedFieldCount: 0,
                isLeaving: false,

                init: function () {
                    purgeOldDrafts();
                    this.snapshotBaseline();
                    this.loadPending();

                    this.onBeforeUnload = function (event) {
                        if (this.unsavedFieldCount > 0 && ! this.isLeaving) {
                            event.preventDefault();
                            event.returnValue = '';
                        }
                    }.bind(this);

                    window.addEventListener('beforeunload', this.onBeforeUnload);
                },

                destroy: function () {
                    window.removeEventListener('beforeunload', this.onBeforeUnload);
                },

                fields: function () {
                    return Array.prototype.slice.call(this.$root.querySelectorAll('[data-draft-field]'));
                },

                normalize: function (field, value) {
                    if (field.type === 'checkbox') {
                        return Boolean(value);
                    }

                    if (value === null || value === undefined || value === '') {
                        return '';
                    }

                    var number = Number(value);

                    return Number.isNaN(number) ? String(value) : String(number);
                },

                serverValue: function (path) {
                    var data = {
                        marks: this.$wire.marks,
                        attendanceMarks: this.$wire.attendanceMarks,
                        combinedMarks: this.$wire.combinedMarks,
                        presentDays: this.$wire.presentDays,
                        workingDays: this.$wire.workingDays,
                    };

                    return path.split('.').reduce(function (value, key) {
                        return value === null || value === undefined ? undefined : value[key];
                    }, data);
                },

                /**
                 * The last saved values, as the server holds them - only the boxes
                 * under the given groups (e.g. ['presentDays']) when given.
                 */
                snapshotBaseline: function (groups) {
                    var baseline = groups ? Object.assign({}, this.baseline) : {};

                    this.fields().forEach(function (field) {
                        var key = field.dataset.draftField;

                        if (! groups || groups.indexOf(key.split('.')[0]) !== -1) {
                            baseline[key] = this.normalize(field, this.serverValue(key));
                        }
                    }, this);

                    this.baseline = baseline;
                },

                /** The boxes on screen whose value differs from the last saved one. */
                currentChanges: function () {
                    var changes = {};

                    this.fields().forEach(function (field) {
                        var key = field.dataset.draftField;
                        var value = this.normalize(field, field.type === 'checkbox' ? field.checked : field.value);

                        if (key in this.baseline && value !== this.baseline[key]) {
                            changes[key] = value;
                        }
                    }, this);

                    return changes;
                },

                /** Only the draft boxes still on the page and still different from the saved value. */
                stillDifferent: function (entries) {
                    var different = {};

                    Object.keys(entries || {}).forEach(function (key) {
                        if (key in this.baseline && entries[key] !== this.baseline[key]) {
                            different[key] = entries[key];
                        }
                    }, this);

                    return different;
                },

                studentCount: function (entries) {
                    var students = {};

                    Object.keys(entries).forEach(function (key) {
                        var parts = key.split('.');

                        // workingDays belongs to no student
                        if (parts.length < 2) {
                            return;
                        }

                        // combinedMarks.{exam id}.{student id}.{field}
                        students[parts[0] === 'combinedMarks' ? parts[2] : parts[1]] = true;
                    });

                    return Object.keys(students).length;
                },

                loadPending: function () {
                    var draft = readStorage(this.storageKey);
                    var entries = this.stillDifferent(draft ? draft.entries : {});

                    if (Object.keys(entries).length === 0) {
                        writeStorage(this.storageKey, {});
                        this.pending = null;

                        return;
                    }

                    this.pending = entries;
                    this.pendingCount = this.studentCount(entries);
                    this.pendingSavedAt = new Date(draft.savedAt).toLocaleString('bn-BD', { dateStyle: 'medium', timeStyle: 'short' });
                },

                /** Called on every keystroke / tick in the table. */
                record: function () {
                    var changes = this.currentChanges();

                    this.unsavedCount = this.studentCount(changes);
                    this.unsavedFieldCount = Object.keys(changes).length;

                    // An old draft not yet restored or discarded is kept alongside the new typing.
                    writeStorage(this.storageKey, this.pending ? Object.assign({}, this.pending, changes) : changes);
                },

                restore: function () {
                    var entries = Object.assign({}, this.pending || {}, this.currentChanges());
                    var wire = this.$wire;

                    this.pending = null;

                    Object.keys(entries).forEach(function (key) {
                        wire.$set(key, entries[key], false);
                    });

                    wire.$commit();

                    this.unsavedCount = this.studentCount(entries);
                    this.unsavedFieldCount = Object.keys(entries).length;
                    writeStorage(this.storageKey, entries);
                },

                discard: function () {
                    if (! window.confirm('খসড়াটি মুছে ফেললে আর ফেরত পাওয়া যাবে না। মুছে ফেলবেন?')) {
                        return;
                    }

                    this.pending = null;
                    this.record();
                },

                /** Save Marks / Excel upload succeeded: the screen (or the saved groups of boxes) now matches the server. */
                saved: function (event) {
                    var groups = event && event.detail && Array.isArray(event.detail.fields) ? event.detail.fields : null;

                    setTimeout(function () {
                        this.snapshotBaseline(groups);

                        if (this.pending) {
                            this.pending = this.stillDifferent(this.pending);
                            this.pendingCount = this.studentCount(this.pending);

                            if (Object.keys(this.pending).length === 0) {
                                this.pending = null;
                            }
                        }

                        this.record();
                    }.bind(this), 0);
                },

                confirmLeave: function (event) {
                    if (this.unsavedFieldCount === 0) {
                        return;
                    }

                    if (! window.confirm(this.unsavedCount + ' জনের মার্কস এখনো সেভ হয়নি। খসড়া এই ব্রাউজারে থেকে যাবে, কিন্তু Save Marks না চাপা পর্যন্ত রেজাল্টে যাবে না। তবুও বের হবেন?')) {
                        event.preventDefault();

                        return;
                    }

                    this.isLeaving = true;
                },
            };
        };
    })();
</script>

export default () => ({
    previewUrl: '',
    downloadUrl: '',
    reviewUrl: '',
    versionEventId: '',
    fileName: '',
    notes: '',
    documentLabel: '',
    documentStatus: '',
    documentStatusLabel: '',
    currentNote: '',
    reviewEvents: [],
    reviewable: false,
    decisionStatus: '',
    documentChoices: [],
    open(data) {
        this.documentChoices = Array.isArray(data) ? data : [data];
        this.$nextTick(() => this.$refs.previewDialog.showModal());
        if (this.documentChoices.length === 1) this.selectDocument(this.documentChoices[0]);
        else this.clearDocument();
    },
    selectDocument(data) {
        this.previewUrl = data.previewUrl;
        this.downloadUrl = data.downloadUrl;
        this.reviewUrl = data.reviewUrl;
        this.versionEventId = data.versionEventId || '';
        this.fileName = data.fileName;
        this.documentLabel = data.label;
        this.documentStatus = data.state;
        this.documentStatusLabel = data.stateLabel;
        this.currentNote = data.note || '';
        try {
            this.reviewEvents = Array.isArray(data.reviewEvents)
                ? data.reviewEvents
                : JSON.parse(data.reviewEvents || '[]');
        } catch {
            this.reviewEvents = [];
        }
        this.reviewable = data.reviewable === 'true';
        if (typeof data.reviewable === 'boolean') this.reviewable = data.reviewable;
        this.notes = data.note || '';
        this.decisionStatus = '';
    },
    clearDocument() {
        this.previewUrl = '';
        this.downloadUrl = '';
        this.reviewUrl = '';
        this.versionEventId = '';
        this.fileName = '';
        this.notes = '';
        this.documentLabel = '';
        this.documentStatus = '';
        this.documentStatusLabel = '';
        this.currentNote = '';
        this.reviewEvents = [];
        this.reviewable = false;
        this.decisionStatus = '';
    },
    submitDecision(status) {
        this.decisionStatus = status;
        this.$nextTick(() => this.$refs.reviewForm.requestSubmit());
    },
    close() {
        this.$refs.previewDialog.close();
    },
    reset() {
        this.previewUrl = '';
        this.downloadUrl = '';
        this.reviewUrl = '';
        this.versionEventId = '';
        this.fileName = '';
        this.notes = '';
        this.documentLabel = '';
        this.documentStatus = '';
        this.documentStatusLabel = '';
        this.currentNote = '';
        this.reviewEvents = [];
        this.reviewable = false;
        this.decisionStatus = '';
        this.documentChoices = [];
    },
});

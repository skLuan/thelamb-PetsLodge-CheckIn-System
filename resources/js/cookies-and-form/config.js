const FORM_CONFIG = {
    STEPS: {
        OWNER_INFO: 1,
        PET_INFO: 2,
        FEEDING_MEDICATION: 3,
        INVENTORY: 4,
        GROOMING: 5,
        THANKS: 6,
    },
    COOKIE_PREFIX: "formStep",
    DEFAULT_COOKIE_DAYS: 7, // Cambiar a 7 días para mayor persistencia
    COOKIE_MAX_AGE: 604800, // 7 días en segundos
    PET_KEY_PREFIX: "pet",

    // Nuevas configuraciones útiles
    MAX_PETS: 10,
    // Form data lives in localStorage (~5MB). This only triggers a console warning.
    STORAGE_WARN_SIZE: 1000000,
    DEBUG_MODE: true, // Para activar logging adicional

    // Shape version of the pl_checkin_data draft. Bump it when a release changes
    // the shape incompatibly; drafts with a NEWER version (e.g. after a rollback)
    // are quarantined instead of half-loaded. See CoreDataManager.validateStoredDraft.
    // v2 (Plan 11): adds `privacyAccepted` (data-processing consent).
    DRAFT_SCHEMA_VERSION: 2,
    // Where an invalid draft is moved, so it can still be inspected/recovered.
    DRAFT_BACKUP_KEY: "pl_checkin_data_backup",
};

// Agregar validaciones para los tipos de feeding
const FEEDING_TYPES = {
    FOOD: "food",
    MEDICATION: "medication",
};

const TIME_SLOTS = {
    MORNING: "morning",
    NOON: "noon",
    AFTERNOON: "afternoon",
    EVENING: "evening",
    NIGHT: "night",
};

const DEFAULT_CHECKIN_STRUCTURE = {
    schemaVersion: FORM_CONFIG.DRAFT_SCHEMA_VERSION,
    date: "",
    id: "",
    user: {
        info: {
            phone: "",
            name: "",
            email: "",
            address: "",
            city: "",
            zip: "",
        },
        emergencyContact: {
            name: "",
            phone: "",
        },
    },
    pets: [],
    grooming: {
        bath: false,
        nails: false,
        grooming: false,
        appointmentDay: "",
        pets: [],
    },
    groomingDetails: "",
    inventory: [],
    inventoryComplete: false,
    groomingAcknowledged: false,
    termsAccepted: false,
    // Data-processing (privacy) policy consent — required by step 5 on the server.
    privacyAccepted: false,
    lastUpdated: "",
    /**
     * Editing mode flag - indicates whether this check-in is being edited
     * @type {Object}
     * @property {boolean} enabled - true when editing existing check-in
     * @property {number|null} checkInId - ID of check-in being edited
     * @property {Object|null} originalData - Snapshot of data at edit start
     */
    editingMode: {
        enabled: false,
        checkInId: null,
        originalData: null,
    },
};

const DEFAULT_PET_STRUCTURE = {
    info: {
        petName: "",
        petColor: "",
        petType: "",
        petBreed: "",
        petAge: "",
        petWeight: "",
        petGender: "",
        petSpayed: "",
    },
    health: {
        unusualHealthBehavior: false,
        healthBehaviors: "",
        warnings: "",
    },
    feeding: [],
    medication: [],
};
export default {
    DEFAULT_CHECKIN_STRUCTURE,
    DEFAULT_PET_STRUCTURE,
    FORM_CONFIG,
    FEEDING_TYPES,
    TIME_SLOTS,
};

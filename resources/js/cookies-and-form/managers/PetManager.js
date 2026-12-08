import { CoreDataManager } from "./CoreDataManager.js";
import { FormDataManager } from "../FormDataManager.js";
import config from "../config.js";

const { DEFAULT_PET_STRUCTURE } = config;

/**
 * Pet Manager - Handles pet data operations
 */
class PetManager {
    /**
     * Agrega una nueva mascota al checkin
     */
    static addPetToCheckin(petData) {
        console.log("DEBUG: Adding pet to checkin with data:", petData);
        console.log("DEBUG: Checking petName in petData:", petData.petName || "NOT FOUND");

        const currentData = CoreDataManager.getCheckinData();
        if (!currentData) return false;

        const { unusualHealthBehavior, healthBehaviorDetails, warnings, ...infoData } = petData;

        const newPet = {
            ...DEFAULT_PET_STRUCTURE,
            info: {
                ...DEFAULT_PET_STRUCTURE.info,
                ...infoData,
            },
            health: {
                unusualHealthBehavior: unusualHealthBehavior === 'yes',
                healthBehaviors: healthBehaviorDetails || '',
                warnings: warnings || '',
            },
            id: this.generatePetId(),
        };

        console.log("DEBUG: New pet structure created:", newPet);
        console.log("DEBUG: New pet info.petName:", newPet.info.petName || "NOT FOUND");

        const updatedPets = [...(currentData.pets || []), newPet];

        return FormDataManager.updateCheckinData({ pets: updatedPets });
    }

    /**
     * Actualiza una mascota específica en el checkin
     */
    static updatePetInCheckin(petIndex, petData) {
        const currentData = CoreDataManager.getCheckinData();
        if (!currentData || !currentData.pets || !currentData.pets[petIndex]) {
            console.warn(`Pet at index ${petIndex} not found`);
            return false;
        }

        const updatedPets = [...currentData.pets];

        const { unusualHealthBehavior, healthBehaviorDetails, warnings, ...infoData } = petData;

        // Merge de datos de la mascota
        updatedPets[petIndex] = CoreDataManager.deepMerge(updatedPets[petIndex], {
            info: { ...infoData },
            health: {
                unusualHealthBehavior: unusualHealthBehavior === 'yes',
                healthBehaviors: healthBehaviorDetails || '',
                warnings: warnings || '',
            },
            lastUpdated: new Date().toISOString(),
        });

        return FormDataManager.updateCheckinData({ pets: updatedPets });
    }

    /**
     * Removes pets from the checkin that have all empty info fields.
     * A pet is considered empty if every key field in its info object is
     * an empty string, null, or undefined.
     * @returns {number} Number of empty pets removed
     */
    static cleanEmptyPets() {
        const currentData = CoreDataManager.getCheckinData();
        if (!currentData || !currentData.pets) return 0;

        const KEY_FIELDS = ['petName', 'petColor', 'petType', 'petBreed', 'petAge', 'petWeight', 'petGender', 'petSpayed'];

        const cleanedPets = currentData.pets.filter(pet => {
            const info = pet?.info || {};
            return KEY_FIELDS.some(field => info[field] !== undefined && info[field] !== null && info[field] !== '');
        });

        const removed = currentData.pets.length - cleanedPets.length;
        if (removed > 0) {
            console.log(`[PetManager] Removed ${removed} empty pet(s) from cookie.`);
            FormDataManager.updateCheckinData({ pets: cleanedPets });
        }
        return removed;
    }

    /**
     * Elimina una mascota específica del checkin
     */
    static removePetFromCheckin(petIndex) {
        const currentData = CoreDataManager.getCheckinData();
        if (!currentData || !currentData.pets || !currentData.pets[petIndex]) {
            console.warn(`Pet at index ${petIndex} not found for removal`);
            return false;
        }

        const updatedPets = currentData.pets.filter((_, index) => index !== petIndex);

        const updates = { pets: updatedPets };
        // grooming.pets holds pet INDEXES: drop the removed one and shift the ones
        // after it, or grooming would silently move to the next pet.
        const groomingPets = currentData.grooming?.pets;
        if (Array.isArray(groomingPets)) {
            updates.grooming = {
                pets: groomingPets
                    .filter((i) => i !== petIndex)
                    .map((i) => (i > petIndex ? i - 1 : i)),
            };
        }

        return FormDataManager.updateCheckinData(updates);
    }

    /**
     * Agrega alimentación o medicamento a una mascota específica
     */
    static addPetFeedingOrMedication(petIndex, type, data) {
        const currentData = CoreDataManager.getCheckinData();
        if (!currentData || !currentData.pets || !currentData.pets[petIndex]) {
            console.warn(`Pet at index ${petIndex} not found`);
            return false;
        }

        const updatedPets = [...currentData.pets];
        const pet = { ...updatedPets[petIndex] };

        if (type === "feeding") {
            pet.feeding = [...(pet.feeding || []), data];
        } else if (type === "medication") {
            pet.medication = [...(pet.medication || []), data];
        }

        pet.lastUpdated = new Date().toISOString();
        updatedPets[petIndex] = pet;

        return FormDataManager.updateCheckinData({ pets: updatedPets });
    }

    /**
     * Actualiza información de salud de una mascota
     */
    static updatePetHealth(petIndex, healthData) {
        const currentData = CoreDataManager.getCheckinData();
        if (!currentData || !currentData.pets || !currentData.pets[petIndex]) {
            console.warn(`Pet at index ${petIndex} not found`);
            return false;
        }

        const updatedPets = [...currentData.pets];
        updatedPets[petIndex] = CoreDataManager.deepMerge(updatedPets[petIndex], {
            health: { ...healthData },
            lastUpdated: new Date().toISOString(),
        });

        return FormDataManager.updateCheckinData({ pets: updatedPets });
    }

    /**
     * Actualiza información de salud de una mascota (simplified version)
     */
    static updatePetHealthInfo(petIndex, healthData) {
        const currentData = CoreDataManager.getCheckinData();
        if (!currentData || !currentData.pets || !currentData.pets[petIndex]) {
            console.warn(`Pet at index ${petIndex} not found for health update`);
            return false;
        }

        const pet = { ...currentData.pets[petIndex] };
        pet.health = { ...pet.health, ...healthData };
        pet.lastUpdated = new Date().toISOString();

        const updatedPets = [...currentData.pets];
        updatedPets[petIndex] = pet;

        return FormDataManager.updateCheckinData({ pets: updatedPets });
    }

    /**
     * Actualiza un elemento específico de alimentación/medicación
     */
    static updateFeedingMedicationItem(petIndex, type, itemIndex, updates) {
        const currentData = CoreDataManager.getCheckinData();
        if (!currentData || !currentData.pets || !currentData.pets[petIndex]) return false;

        const pet = { ...currentData.pets[petIndex] };
        const array = type === 'feeding' ? pet.feeding : pet.medication;

        if (array && array[itemIndex]) {
            array[itemIndex] = { ...array[itemIndex], ...updates };
            pet.lastUpdated = new Date().toISOString();

            const updatedPets = [...currentData.pets];
            updatedPets[petIndex] = pet;

            return FormDataManager.updateCheckinData({ pets: updatedPets });
        }

        return false;
    }

    /**
     * Elimina un elemento específico de alimentación/medicación
     */
    static removeFeedingMedicationItem(petIndex, type, itemIndex) {
        const currentData = CoreDataManager.getCheckinData();
        if (!currentData || !currentData.pets || !currentData.pets[petIndex]) return false;

        const pet = { ...currentData.pets[petIndex] };
        const array = type === 'feeding' ? pet.feeding : pet.medication;

        if (array && array[itemIndex]) {
            array.splice(itemIndex, 1); // Remove the item
            pet.lastUpdated = new Date().toISOString();

            const updatedPets = [...currentData.pets];
            updatedPets[petIndex] = pet;

            return FormDataManager.updateCheckinData({ pets: updatedPets });
        }

        return false;
    }

    /**
     * Obtiene todas las mascotas en formato compatible con el código legacy
     */
    static getAllPetsFromCheckin() {
        const checkinData = CoreDataManager.getCheckinData();
        if (!checkinData || !checkinData.pets) return [];

        return checkinData.pets.map((pet, index) => ({
            index: index,
            // Propiedades planas para compatibilidad
            petName: pet.info?.petName || "",
            petType: pet.info?.petType || "",
            petColor: pet.info?.petColor || "",
            petBreed: pet.info?.petBreed || "",
            petAge: pet.info?.petAge || "",
            petWeight: pet.info?.petWeight || "",
            petGender: pet.info?.petGender || "",
            petSpayed: pet.info?.petSpayed || "",
            // Estructura completa
            ...pet,
        }));
    }

    /**
     * Genera un ID único para una mascota
     */
    static generatePetId() {
        return (
            "pet_" + Date.now() + "_" + Math.random().toString(36).substr(2, 9)
        );
    }
}

export { PetManager };
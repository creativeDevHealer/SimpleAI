<template>
    <v-container class="add-issue-container">

        <!-- Skeleton Loader בזמן טעינת העמוד -->
        <div v-if="pageLoading" class="add-issue-card skeleton-page">

            <!-- Header skeleton - מחקה את issue-info-section -->
            <div class="skel-header-section">
                <div class="skel-badge skel-shine"></div>
                <div class="skel-header-text">
                    <div class="skel-line skel-shine" style="width:140px;height:20px;border-radius:6px"></div>
                    <div class="skel-line skel-shine" style="width:100px;height:14px;border-radius:4px;margin-top:8px">
                    </div>
                </div>
            </div>

            <!-- AI button skeleton -->
            <div class="skel-ai-row">
                <div class="skel-ai-btn skel-shine"></div>
            </div>

            <!-- Quick tags skeleton -->
            <div class="skel-section">
                <div class="skel-label skel-shine"></div>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <div class="skel-chip skel-shine" v-for="n in 4" :key="'tag' + n"></div>
                </div>
            </div>

            <!-- שם התקלה -->
            <div class="skel-section">
                <div class="skel-label skel-shine"></div>
                <div class="skel-input skel-shine"></div>
            </div>

            <!-- ליקוי -->
            <div class="skel-section">
                <div class="skel-label skel-shine"></div>
                <div class="skel-input skel-shine" style="height:48px"></div>
                <div class="skel-input skel-shine" style="height:48px;margin-top:8px;opacity:0.6"></div>
            </div>

            <!-- תמונות -->
            <div class="skel-section">
                <div class="skel-label skel-shine"></div>
                <div class="skel-images-row">
                    <div class="skel-image-card skel-shine" v-for="n in 3" :key="'img' + n"></div>
                    <div class="skel-image-add skel-shine"></div>
                </div>
            </div>

            <!-- תקנים -->
            <div class="skel-section">
                <div class="skel-label skel-shine"></div>
                <div style="display:flex;gap:12px">
                    <div class="skel-icon-btn skel-shine"></div>
                    <div class="skel-icon-btn skel-shine"></div>
                </div>
            </div>

            <!-- עלות + סטטוס -->
            <div class="skel-section">
                <div class="skel-label skel-shine"></div>
                <div style="display:flex;gap:16px">
                    <div class="skel-radio skel-shine" v-for="n in 2" :key="'r' + n"></div>
                </div>
            </div>
            <div class="skel-section">
                <div class="skel-label skel-shine"></div>
                <div style="display:flex;gap:16px">
                    <div class="skel-radio skel-shine" v-for="n in 4" :key="'s' + n"></div>
                </div>
            </div>

            <!-- כפתורי שמירה -->
            <div class="skel-actions-row">
                <div class="skel-save-btn skel-shine"></div>
                <div class="skel-save-btn skel-shine" style="opacity:0.7"></div>
            </div>
        </div>

        <v-card v-else class="add-issue-card" elevation="0">
            <!-- כותרת העמוד -->
            <!-- <div class="page-header">
                <h1 class="page-title">
                    {{ isEditMode ? $t('issue.add.editTitle', 'עריכת תקלה') : $t('issue.add.title', 'הזנת תקלה') }}
                </h1>
            </div> -->

            <!-- תצוגת קטגוריה ותקלה -->
            <div class="issue-info-section">
                <div class="number-badge">{{ issueNumber }}</div>
                <div class="category-info">
                    <!-- אם יש קטגוריה - תצוגה בלבד (ללא אפשרות שינוי) -->
                    <div v-if="category_name" class="category-name">
                        <v-icon size="18" class="me-1">{{ category_icon || 'mdi-tag' }}</v-icon>
                        {{ category_name }}
                    </div>
                    <!-- אם אין קטגוריה - כפתור שיוך בעיצוב של שם קטגוריה -->
                    <div v-else class="category-name assign-mode" @click="openCategoryDialog">
                        <v-icon size="18" class="me-1">mdi-tag-plus</v-icon>
                        {{ $t('issue.add.assignCategory', 'שייך קטגוריה') }}
                    </div>
                    <div class="issue-name" v-if="name">{{ name }}</div>
                </div>
                <!-- <div class="mode-badge" :class="isEditMode ? 'edit-mode' : 'new-mode'">
                    <v-icon size="16" color="white">{{ isEditMode ? 'mdi-pencil' : 'mdi-plus-circle' }}</v-icon>
                    <span>{{ isEditMode ? $t('issue.add.editMode', 'מצב עריכה') : $t('issue.add.newIssue', 'תקלה חדשה')
                    }}</span>
                </div> -->
            </div>

            <!-- כפתור AI -->
            <div class="ai-section">
                <v-btn variant="flat" size="large" color="primary" @click="openAIDialog" prepend-icon="mdi-robot"
                    class="ai-btn">
                    {{ $t('issue.add.simpleAI') }}
                </v-btn>
            </div>

            <v-form ref="formRef" @submit.prevent="saveIssue" validate-on="submit">

                <!-- תגיות מהירות -->
                <div class="form-section" v-if="tags.length > 0">
                    <label class="form-label">{{ $t('issue.add.quickTags', 'תגיות מהירות') }}</label>
                    <div class="tags-scroll-wrapper">
                        <div class="tags-container">
                            <v-chip v-for="tag in tags" :key="tag.uuid" class="tag-chip" color="primary"
                                variant="outlined" @click="applyTag(tag)">
                                <v-icon start size="small">mdi-tag</v-icon>
                                {{ tag.name }}
                            </v-chip>
                        </div>
                    </div>
                </div>


                <!-- שם התקלה -->
                <div class="form-section">
                    <label class="form-label">{{ $t('issue.add.issueName', 'שם התקלה') }}</label>
                    <v-text-field ref="nameFieldRef" v-model="name" variant="outlined" density="comfortable"
                        :placeholder="$t('issue.add.issueNamePlaceholder', 'לדוגמה: סדק במרפסת')" hide-details
                        class="issue-name-field" maxlength="70" counter>
                    </v-text-field>
                </div>

                <!-- הליקוי -->
                <div class="form-section">
                    <div class="label-with-action">
                        <label class="form-label">{{ $t('issue.add.defect', 'הליקוי') }}</label>
                        <v-btn icon variant="text" size="small" color="success" @click="addDefectField">
                            <v-icon>mdi-plus-circle</v-icon>
                        </v-btn>
                    </div>
                    <div v-for="(defect, index) in activeDefects" :key="defect.uuid" class="defect-item">
                        <div class="defect-number-badge">{{ defectNumbers[index] }}</div>
                        <DefectAutocompleteField v-model="defect.description"
                            :placeholder="$t('issue.add.defectPlaceholder', 'תיאור הליקוי...')"
                            :show-remove="activeDefects.length > 1" @remove="removeDefectField(index)" />
                    </div>
                </div>

                <!-- המלצה -->
                <div class="form-section">
                    <label class="form-label">{{ $t('issue.add.recommendation', 'המלצה') }}</label>
                    <DefectAutocompleteField v-model="form.recommendation" autocomplete-field="recommendation"
                        :placeholder="$t('issue.add.recommendationPlaceholder', 'המלצה לטיפול...')" />
                </div>

                <!-- תיאור מקום הליקוי -->
                <div class="form-section">
                    <label class="form-label">{{ $t('issue.add.location', 'תיאור מקום הליקוי') }}</label>
                    <DefectAutocompleteField v-model="form.location" autocomplete-field="location" :rows="1"
                        :placeholder="$t('issue.add.locationPlaceholder', 'מיקום הליקוי...')" />
                </div>

                <!-- תמונה להמחשה -->
                <div class="form-section">
                    <label class="form-label">{{ $t('issue.add.images', 'תמונה להמחשה') }}</label>
                    <div class="images-upload">
                        <VueDraggable v-model="draggableImages" :animation="200" handle=".image-drag-handle"
                            class="images-draggable" @end="onImageDragEnd">
                            <div v-for="(image, index) in draggableImages" :key="image.uuid" class="image-item"
                                :data-uuid="image.uuid">
                                <div v-if="draggableImages.length > 1" class="image-drag-handle"
                                    :title="$t('issue.add.dragImage', 'גרור לשינוי סדר')">
                                    <v-icon size="22">mdi-drag-horizontal</v-icon>
                                </div>
                                <img :src="getImageSrc(image)" :alt="t('common.image')" class="image-preview" />
                                <v-text-field v-model="image.caption" variant="outlined" density="compact"
                                    :placeholder="$t('issue.add.imageCaption', 'כותרת לתמונה (אופציונלי)')" hide-details
                                    class="mt-2">
                                </v-text-field>
                                <!-- badge תמונה שנערכה -->
                                <div v-if="image.isEdited" class="edited-badge mt-2">
                                    <v-icon size="16" color="success">mdi-check-circle</v-icon>
                                    <span>{{ $t('issue.add.imageEdited', 'תמונה נערכה') }}</span>
                                </div>
                                <!-- כפתור ערוך + מחק לכל תמונה -->
                                <div class="image-action-btns mt-3">
                                    <button type="button" class="img-action-btn img-action-btn--edit"
                                        @click="handleEditButtonClick(image.uuid, 'draw')">
                                        <v-icon size="18">mdi-pencil</v-icon>
                                        <span>{{ $t('issue.add.editAgain', 'ערוך') }}</span>
                                    </button>
                                    <button type="button" class="img-action-btn img-action-btn--delete"
                                        @click="removeImage(image.uuid)">
                                        <v-icon size="18">mdi-delete-outline</v-icon>
                                        <span>{{ $t('common.delete', 'מחק') }}</span>
                                    </button>
                                </div>
                            </div>
                        </VueDraggable>
                        <div ref="uploadButtonsRef" class="upload-buttons circle-style">
                            <div class="circle-upload-btn camera-btn" @click="openCamera">
                                <div class="circle-icon camera-icon">
                                    <v-icon size="32">mdi-camera</v-icon>
                                </div>
                                <span class="circle-btn-text">{{ $t('issue.add.takePhoto', 'צלם תמונה') }}</span>
                            </div>
                            <div class="circle-upload-btn gallery-btn" @click="openGallery">
                                <div class="circle-icon gallery-icon">
                                    <v-icon size="32">mdi-image-multiple</v-icon>
                                </div>
                                <span class="circle-btn-text">{{ $t('issue.add.fromGallery', 'מהגלריה') }}</span>
                            </div>
                        </div>
                        <input ref="cameraInput" type="file" accept="image/*" capture="environment"
                            @change="handleImageUpload($event, { fromCamera: true })" style="display: none" multiple />
                        <input ref="imageInput" type="file" accept="image/*" @change="handleImageUpload"
                            style="display: none" multiple />
                    </div>
                </div>

                <!-- תקן וכללי מקצוע -->
                <div class="form-section">
                    <label class="form-label">{{ $t('issue.add.standards', 'תקן וכללי מקצוע') }}</label>
                    <div class="standards-buttons-row iconpad-row">
                        <v-btn variant="text" class="iconpad-standards-btn" @click="openStandardsDialog" :ripple="true">
                            <span class="iconpad-circle">
                                <v-icon size="28" color="#444">mdi-file-document-outline</v-icon>
                            </span>
                            <span class="btn-label iconpad-label">{{ $t('issue.add.selectStandards', 'בחר תקנים')
                                }}</span>
                        </v-btn>
                        <v-btn variant="text" class="iconpad-drive-btn" @click="uploadDriveImage" :ripple="true">
                            <span class="iconpad-circle">
                                <v-icon size="28" color="#444">mdi-cloud-upload-outline</v-icon>
                            </span>
                            <span class="btn-label iconpad-label">{{ $t('issue.add.uploadFromDrive', 'העלאה מדרייב')
                                }}</span>
                        </v-btn>
                    </div>
                    <div v-if="activeStandards.length > 0" class="selected-standards">
                        <div v-for="(standard, index) in activeStandards" :key="standard.uuid || index"
                            class="standard-item">
                            <img v-if="standard.standard_image" :src="getImageSrc(standard.standard_image)" :alt="t('common.standard')"
                                class="standard-image-full" />
                            <v-btn icon variant="text" size="small" color="error" @click="removeStandard(standard)"
                                class="delete-standard-btn">
                                <v-icon>mdi-close</v-icon>
                            </v-btn>
                        </div>
                    </div>
                    <input ref="driveImageInput" type="file" accept="image/*" @change="handleStandardImageUpload"
                        style="display: none" multiple />
                </div>

                <!-- הזן תקן בכתיבה עצמית -->
                <div class="form-section">
                    <label class="form-label">{{ $t('issue.add.customStandard', 'הזן תקן בכתיבה עצמית') }}</label>
                    <v-textarea v-model="form.custom_standard" variant="outlined" density="comfortable" rows="2"
                        :placeholder="$t('issue.add.customStandardPlaceholder', 'תקן מותאם אישית...')" hide-details>
                    </v-textarea>
                </div>

                <!-- עלות -->
                <div class="form-section">
                    <label class="form-label">{{ $t('issue.add.cost', 'עלות') }}</label>
                    <v-radio-group v-model="form.has_cost" inline hide-details>
                        <v-radio :label="$t('issue.add.noCost', 'ללא עלות')" :value="false"></v-radio>
                        <v-radio :label="$t('issue.add.withCost', 'עלות')" :value="true"></v-radio>
                    </v-radio-group>

                    <!-- שדות עלות -->
                    <div v-if="form.has_cost" class="cost-fields">
                        <v-row>
                            <v-col cols="12" md="4">
                                <v-text-field v-model.number="form.price_per_unit" type="number" variant="outlined"
                                    density="comfortable" :label="$t('issue.add.pricePerUnit', 'מחיר ליחידה')"
                                    hide-details>
                                </v-text-field>
                            </v-col>
                            <v-col cols="12" md="4">
                                <v-text-field v-model.number="form.quantity" type="number" variant="outlined"
                                    density="comfortable" :label="$t('issue.add.quantity', 'כמות')" hide-details>
                                </v-text-field>
                            </v-col>
                            <v-col cols="12" md="4">
                                <v-select v-model="form.unit" :items="unitOptions" variant="outlined"
                                    density="comfortable" :label="$t('issue.add.unit', 'יחידת מידה')" hide-details>
                                </v-select>
                            </v-col>
                        </v-row>
                        <div class="total-cost">
                            <strong>{{ $t('issue.add.totalCost', 'סה"כ') }}: </strong>
                            {{ totalCost }} ₪
                        </div>
                    </div>
                </div>

                <!-- סטטוס -->
                <div class="form-section">
                    <label class="form-label">{{ $t('issue.add.status', 'סטטוס') }}</label>
                    <v-radio-group v-model="form.status" inline hide-details>
                        <v-radio :label="$t('issue.add.notDisplay', t('common.dontDisplay'))" value="not-display"></v-radio>
                        <v-radio :label="$t('issue.add.notRelevant', t('issue.status.notRelevant'))" value="not-relevant"></v-radio>
                        <v-radio :label="$t('issue.add.handled', t('issue.status.handled'))" value="completed"></v-radio>
                        <v-radio :label="$t('issue.add.partiallyHandled', 'טופל חלקית')"
                            value="partially-handled"></v-radio>
                        <v-radio :label="$t('issue.add.notHandled', t('issue.status.notHandled'))" value="not-handled"></v-radio>
                    </v-radio-group>
                </div>

                <div class="form-section">
                    <label class="form-label">{{ $t('issue.add.controlStatus', 'סטטוס בקרה') }}</label>
                    <v-radio-group v-model="form.control_status" inline hide-details>
                        <v-radio :label="$t('issue.add.notDisplay', t('common.dontDisplay'))" value="not-display"></v-radio>
                        <v-radio :label="$t('issue.add.controlValid', 'תקין')" value="valid"></v-radio>
                        <v-radio :label="$t('issue.add.controlInvalid', 'לא תקין')" value="invalid"></v-radio>
                        <v-radio :label="$t('issue.add.controlNeedsImprovement', 'נדרש לשפר')"
                            value="needs-improvement"></v-radio>
                        <v-radio :label="$t('issue.add.notRelevant', t('issue.status.notRelevant'))" value="not-relevant"></v-radio>
                    </v-radio-group>
                </div>

                <div v-if="authStore.canViewAllIssues" class="form-section">
                    <label class="form-label">{{ $t('issue.add.assignedTo', 'לטיפול') }}</label>
                    <div class="assignment-row">
                        <v-select v-model="form.assigned_user_id" :items="organizationMembers" item-title="name"
                            item-value="id" :placeholder="$t('issue.add.selectAssignee', 'בחר חבר ארגון')"
                            :loading="membersLoading" variant="outlined" density="comfortable"
                            class="assignment-field" clearable hide-details>
                        </v-select>
                        <v-tooltip v-if="isEditMode" location="top">
                            <template #activator="{ props: tooltipProps }">
                                <v-btn v-bind="tooltipProps" icon="mdi-email-sync-outline" variant="outlined"
                                    color="primary" class="resend-assignment-btn" :loading="isResendingAssignment"
                                    :disabled="!canResendAssignment" @click="resendAssignmentNotification"
                                    :aria-label="$t('issue.add.resendAssignmentNotification')">
                                </v-btn>
                            </template>
                            {{ $t('issue.add.resendAssignmentNotification') }}
                        </v-tooltip>
                    </div>
                </div>

                <!-- כפתורי פעולה -->
                <div class="action-buttons"
                    :style="{ paddingBottom: bottomInset > 0 ? `${bottomInset + 12}px` : '12px' }">
                    <!-- Progress Bar במהלך שמירה -->
                    <div v-if="isSaving" class="saving-progress">
                        <v-progress-linear indeterminate color="primary" height="6" class="mb-2"></v-progress-linear>
                        <div class="saving-text">{{ $t('issue.add.saving', 'שומר...') }}</div>
                    </div>

                    <!-- כפתורים - מוצגים רק כאשר לא שומרים -->
                    <template v-else>
                        <v-btn variant="flat" size="large" color="success" @click="saveAndAddAnother"
                            class="save-same-btn">
                            {{ $t('issue.add.saveAndAddSame') }}
                        </v-btn>
                        <v-btn variant="flat" size="large" color="primary" type="submit" class="save-btn">
                            {{ $t('issue.add.saveAndContinue', 'שמור והמשך') }}
                        </v-btn>
                    </template>
                </div>
            </v-form>
        </v-card>

        <!-- Dialog לבחירת תקנים -->
        <div v-if="showStandardsDialog" class="std-dialog-overlay" @click.self="showStandardsDialog = false">
            <div class="std-dialog">
                <h2 class="std-dialog-title">
                    <span class="std-dialog-title-icon">📖</span>
                    {{ $t('issue.add.selectStandards', 'בחר תקנים') }}
                </h2>

                <div class="standards-dialog-content">
                    <!-- loader בזמן טעינה -->
                    <div v-if="loadingStandards" class="standards-loading">
                        <v-progress-circular indeterminate color="primary" size="48" />
                        <p class="mt-3 text-medium-emphasis">{{ $t('issue.add.loadingStandards', 'טוען תקנים...') }}</p>
                    </div>

                    <!-- בחירת מקצוע -->
                    <div v-else-if="!selectedStandardCategory">
                        <h3 class="dialog-subtitle">{{ $t('issue.add.selectProfession', 'בחר מקצוע') }}</h3>
                        <div class="std-search-box">
                            <span class="std-search-icon">🔍</span>
                            <input v-model="standardsSearchQuery" class="std-search-input"
                                :placeholder="$t('issue.add.searchProfession', 'חפש מקצוע...')" />
                        </div>
                        <div class="standard-categories">
                            <div v-for="category in filteredStandardCategories" :key="category.id"
                                @click="selectStandardCategory(category)" class="standard-category-card">
                                <h4>{{ category.name }}</h4>
                            </div>
                        </div>
                        <div v-if="filteredStandardCategories.length === 0" class="no-results">
                            {{ $t('issue.add.noProfessionFound', 'לא נמצאו מקצועות') }}
                        </div>
                    </div>

                    <!-- בחירת תקן -->
                    <div v-else>
                        <button class="std-back-btn"
                            @click="selectedStandardCategory = null; subStandardsSearchQuery = ''">
                            ← {{ $t('common.back', t('common.back')) }}
                        </button>
                        <h3 class="dialog-subtitle">{{ $t('issue.add.selectSubCategory', 'בחר את סוג התקן לסוג הליקוי')
                        }}</h3>
                        <div class="std-search-box">
                            <span class="std-search-icon">🔍</span>
                            <input v-model="subStandardsSearchQuery" class="std-search-input"
                                :placeholder="$t('issue.add.searchStandard', 'חפש תקן...')" />
                        </div>
                        <div class="standard-subcategories">
                            <div v-for="sub in filteredSubCategories" :key="sub.id" @click="addStandardToIssue(sub)"
                                class="standard-sub-card">
                                <h4>{{ sub.name }}</h4>
                                <button v-if="sub.standard_image" type="button" class="standard-preview-btn"
                                    :title="$t('issue.add.previewStandard', 'תצוגת התקן')"
                                    :aria-label="$t('issue.add.previewStandardNamed', { name: sub.name })"
                                    @click.stop="openStandardPreview(sub)">
                                    <v-icon size="22">mdi-eye-outline</v-icon>
                                </button>
                            </div>
                        </div>
                        <div v-if="filteredSubCategories.length === 0" class="no-results">
                            {{ $t('issue.add.noStandardFound', 'לא נמצאו תקנים') }}
                        </div>
                    </div>
                </div>

                <div class="std-dialog-actions">
                    <button class="btn btn-secondary" @click="showStandardsDialog = false">
                        {{ $t('common.close', t('common.close')) }}
                    </button>
                </div>
            </div>
        </div>

        <v-dialog v-model="showStandardPreviewDialog" max-width="900" @after-leave="clearStandardPreview">
            <v-card class="modern-dialog-card standard-preview-dialog">
                <div class="modern-dialog-header">
                    <div class="modern-dialog-icon-wrap icon-primary">
                        <v-icon size="24" color="white">mdi-eye-outline</v-icon>
                    </div>
                    <h3 class="modern-dialog-title">{{ previewStandard?.name }}</h3>
                    <v-spacer />
                    <v-btn icon variant="text" size="small"
                        :aria-label="$t('common.close', t('common.close'))" @click="showStandardPreviewDialog = false">
                        <v-icon>mdi-close</v-icon>
                    </v-btn>
                </div>
                <div class="standard-preview-body">
                    <v-img v-if="previewStandardImageSrc" :src="previewStandardImageSrc"
                        :alt="previewStandard?.name || $t('issue.add.previewStandard', 'תצוגת התקן')"
                        max-height="70vh" contain />
                </div>
            </v-card>
        </v-dialog>

        <!-- Dialog ל-AI -->
        <AiIssueDialog v-model="showAIDialog" @apply="applyAiResult" />

        <!-- Dialog לבחירת מקור עריכת תמונה -->
        <EditSourceDialog ref="editSourceDialogRef" @open-editor="onEditSource" />

        <!-- Dialog לבחירת/עדכון קטגוריה -->
        <v-dialog v-model="showCategoryDialog" max-width="600">
            <v-card>
                <v-card-title class="dialog-title">
                    <v-icon color="primary" class="me-2">mdi-tag-multiple</v-icon>
                    {{ $t('issue.add.selectCategory', 'בחר קטגוריה') }}
                </v-card-title>
                <v-card-text class="category-dialog-content">
                    <!-- שדה חיפוש קטגוריה -->
                    <v-text-field v-model="categorySearchQuery" variant="outlined" density="comfortable"
                        :placeholder="$t('issue.add.searchCategory', 'חפש קטגוריה...')" prepend-inner-icon="mdi-magnify"
                        hide-details class="mb-4"></v-text-field>

                    <div v-if="filteredCategories.length > 0" class="categories-list">
                        <v-card v-for="category in filteredCategories" :key="category.uuid || category.name"
                            @click="selectCategory(category)" class="category-card mb-2" elevation="1" hover>
                            <div class="category-card-content">
                                <v-icon :icon="category.icon || 'mdi-tag'" size="24" color="primary"
                                    class="me-2"></v-icon>
                                <h4>{{ category.name }}</h4>
                            </div>
                        </v-card>
                    </div>
                    <div v-else class="no-results">
                        <v-icon size="48" color="grey">mdi-folder-open-outline</v-icon>
                        <p>{{ $t('issue.add.noCategoriesFound', 'לא נמצאו קטגוריות') }}</p>
                        <p class="text-caption">{{ $t('issue.add.createFirstCategory', ' ') }}</p>
                    </div>
                </v-card-text>
                <v-card-actions>
                    <v-spacer></v-spacer>
                    <v-btn color="primary" variant="elevated" @click="showCategoryDialog = false">
                        {{ $t('common.close', t('common.close')) }}
                    </v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <!-- רכיב עורך תמונות -->
        <!-- Removed - now using separate page -->
    </v-container>
</template>

<script setup>
import { ref, computed, onMounted, inject, onUnmounted, watch, nextTick } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useReportStore } from '@/stores/report'
import { useAuthStore } from '@/stores/auth'
import { getImgUrl } from '@/utils/urlHelper'
import { useSnackbar } from '@/composables/useSnackbar'
import { useUploadStatus } from '@/composables/useUploadStatus'
import { fetchApi } from '@/plugins/axios'
import syncService from '@/services/SyncService'
import { compressImage, compressBase64Image } from '@/utils/imageCompression'
import { getCaptureLocation, stampPhoto } from '@/utils/photoStamp'
import AiIssueDialog from '@/components/issues/AiIssueDialog.vue'
import EditSourceDialog from '@/components/issues/EditSourceDialog.vue'
import DefectAutocompleteField from '@/components/issues/DefectAutocompleteField.vue'
import { VueDraggable } from 'vue-draggable-plus'
import databaseService from '@/services/DatabaseService'
import { Capacitor } from '@capacitor/core'
import { Camera, CameraDirection, CameraResultType, CameraSource } from '@capacitor/camera'
import * as imageEditorStore from '@/stores/imageEditorStore'
import fileStorageService from '@/services/FileStorageService'
import networkService from '@/services/NetworkService'

// Props from App.vue
const props = defineProps({
    bottomInset: {
        type: Number,
        default: 0
    }
})

const { t } = useI18n()
const router = useRouter()
const route = useRoute()
const reportStore = useReportStore()
const authStore = useAuthStore()
const { showSnackbar } = useSnackbar()
const { isUploading } = useUploadStatus()
const setBackButton = inject('setBackButton')

// UUID של תמונה שנערכה — לגלילה בסוף onMounted
const _scrollToImageUuid = ref(null)

// Helper function for UUID generation with fallback for older browsers
const generateUUID = () => {
    if (typeof crypto !== 'undefined' && crypto.randomUUID) {
        return crypto.randomUUID()
    }
    // Fallback for older browsers or non-secure contexts
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = Math.random() * 16 | 0
        const v = c === 'x' ? r : (r & 0x3 | 0x8)
        return v.toString(16)
    })
}

// קבלת נתונים מה-route - שמירה ב-refs כדי שלא יאבדו אחרי resetForm
const report_id = computed(() => route.params.reportId)
const issue_id = computed(() => route.params.issueId)

// נתוני קטגוריה - נשמרים ב-refs קבועים
const category_id = ref('')
const category_uuid = ref('')
const category_name = ref('')
const category_icon = ref('')
const category_number = ref(1)

// Refs
const formRef = ref(null)
const imageInput = ref(null)
const cameraInput = ref(null)
const driveImageInput = ref(null)
const uploadButtonsRef = ref(null)

// State
const showAIDialog = ref(false)
const showStandardsDialog = ref(false)
const showStandardPreviewDialog = ref(false)
const showCategoryDialog = ref(false)
const selectedStandardCategory = ref(null)
const previewStandard = ref(null)
const previewStandardImageSrc = ref('')
const standardsSearchQuery = ref('')
const subStandardsSearchQuery = ref('')
const categorySearchQuery = ref('')
const name = ref('')
const nameFieldRef = ref(null) // ref לשדה שם התקלה לצורך focus
const isAddingAnother = ref(false) // flag לסימון מצב "שמור והוסף תקלה נוספת"
const lastCategoryIssueCount = ref(0) // סה"כ תקלות באותה קטגוריה - מתעדכן כל פעם שמוסיפים
const isSaving = ref(false) // flag למניעת שמירה כפולה
const isEditMode = computed(() => !!issue_id.value && !isAddingAnother.value)
const pageLoading = ref(true)
const currentIssue = ref(null)
const tags = ref([]) // תגיות מהירות
const organizationMembers = ref([])
const membersLoading = ref(false)
const isResendingAssignment = ref(false)
const canResendAssignment = computed(() => {
    const savedAssigneeId = Number(currentIssue.value?.assigned_user_id || 0)
    const selectedAssigneeId = Number(form.value.assigned_user_id || 0)
    const notificationPending = currentIssue.value?.assignment_email_queued_at
        && !currentIssue.value?.assignment_email_sent_at

    return isEditMode.value
        && savedAssigneeId > 0
        && savedAssigneeId === selectedAssigneeId
        && !notificationPending
        && !isResendingAssignment.value
})

// Image Editor - dialog for choosing edit source (original vs edited)
const editSourceDialogRef = ref(null)

// כפתור ערוך: מעביר ל-EditSourceDialog שיחליט אם להציג דיאלוג או לפתוח ישיר
const handleEditButtonClick = (uuid, mode) => {
    const img = images.value.find(i => i.uuid === uuid)
    editSourceDialogRef.value.open(uuid, mode, !!img?.isEdited)
}

// האזנה ל-emit מה-EditSourceDialog
const onEditSource = ({ uuid, mode, useEdited }) => {
    openImageEditor(uuid, mode, useEdited)
}

// Form data
const form = ref({
    recommendation: '',
    location: '',
    custom_standard: '',
    has_cost: false,
    price_per_unit: 0,
    quantity: 1,
    unit: 'יחידה',
    status: 'not-display',
    control_status: 'not-display',
    assigned_user_id: null
})

// ליקויים - מערך של אובייקטים עם uuid ו-deleted_at
const defects = ref([{ uuid: generateUUID(), description: '', deleted_at: null }])
const images = ref([])
const selectedStandards = ref([])

// Computed: filtered active items (avoid repeated .filter() in template)
const activeDefects = computed(() => defects.value.filter(d => !d.deleted_at))
const activeImages = computed(() => images.value.filter(img => !img.deleted_at))
const activeStandards = computed(() => selectedStandards.value.filter(s => !s.deleted_at))

// גרירה לשינוי סדר תמונות ההמחשה — getter מחזיר את התמונות הפעילות,
// setter מסדר מחדש את images.value ומעדכן display_order (התמונות המחוקות נשמרות בסוף).
const draggableImages = computed({
    get: () => activeImages.value,
    set: (newOrder) => {
        const deleted = images.value.filter(img => img.deleted_at)
        newOrder.forEach((img, i) => { img.display_order = i })
        images.value = [...newOrder, ...deleted]
    }
})

// סיום גרירת תמונה — במצב עריכה מסנכרן את הסדר לשרת דרך נקודת הקצה הייעודית.
// בתקלה חדשה: הסדר נשמר עם השמירה הרגילה (display_order ב-prepareIssueData).
const onImageDragEnd = async () => {
    if (isEditMode.value && currentIssue.value?.uuid) {
        const orderedUuids = activeImages.value.map(img => img.uuid)
        if (orderedUuids.length > 0) {
            await reportStore.reorderImages(currentIssue.value.uuid, orderedUuids)
        }
    }
}

const totalCost = computed(() => {
    if (!form.value.has_cost) return 0
    return (form.value.price_per_unit * form.value.quantity).toFixed(2)
})

// רענון תמונות כשהעלאה ברקע מסיימת בזמן עריכה
watch(
    () => currentIssue.value?.uuid ? isUploading(currentIssue.value.uuid) : false,
    (uploading, wasUploading) => {
        if (!uploading && wasUploading && isEditMode.value && currentIssue.value) {
            loadIssueData(currentIssue.value)
        }
    }
)

// עדכון הטופס כשהתקלות משתנות ב-Store (אחרי סנכרון)
watch(
    () => reportStore.issues,
    (newIssues) => {
        // רק במצב עריכה אמיתי (לא במצב "הוסף תקלה נוספת"), ורק אם יש תקלה נוכחית
        if (isEditMode.value && currentIssue.value && !isAddingAnother.value) {
            const updatedIssue = newIssues.find(i =>
                i.uuid === currentIssue.value.uuid || i.id === currentIssue.value.id
            )
            if (updatedIssue && updatedIssue.updated_at !== currentIssue.value.updated_at) {
                loadIssueData(updatedIssue)
            }
        }
    },
    { deep: true }
)

// פונקציה לטעינת נתוני תקלה לטופס
const loadIssueData = (issue) => {
    currentIssue.value = issue
    name.value = issue.name || ''

    // טעינת נתוני קטגוריה מהתקלה
    // השדות במסד הנתונים: category_id, category_name, category_icon, categoryNumber
    if (issue.category_id || issue.category_name) {
        category_id.value = issue.category_id || ''
        category_uuid.value = issue.category_id || '' // אין category_uuid - משתמשים ב-category_id
        category_name.value = issue.category_name || ''
        category_icon.value = issue.category_icon || ''
        category_number.value = issue.categoryNumber || 1
    }

    // טעינת ליקויים (כולל מחוקים - נשמור אותם עם deleted_at)
    if (issue.defects && issue.defects.length > 0) {
        defects.value = issue.defects.map(d => ({
            uuid: d.uuid || generateUUID(),
            id: d.id,
            description: d.description || '',
            deleted_at: d.deleted_at || null
        }))
    }

    // טעינת שאר הנתונים
    form.value = {
        recommendation: issue.recommendation || '',
        location: issue.location || '',
        custom_standard: issue.custom_standard || '',
        has_cost: issue.has_cost === true || issue.has_cost === 1 || issue.has_cost === "1",
        price_per_unit: issue.price_per_unit || 0,
        quantity: issue.quantity || 1,
        unit: issue.unit || 'יחידה',
        status: issue.status || 'not-display',
        control_status: issue.control_status || 'not-display',
        assigned_user_id: issue.assigned_user_id ? Number(issue.assigned_user_id) : null
    }

    // טעינת תמונות (כולל מחוקות - נשמור אותן עם deleted_at)
    // אם כבר שוחזרו תמונות מ-imageEditorStore - לא דורסים אותן
    const hasRestoredImages = images.value.length > 0 && images.value.some(img =>
        img.file || img.editedPreview || img.basePreview
    )

    console.log('📥 [LOAD ISSUE DATA] Loading images:', {
        issueUuid: issue.uuid,
        hasRestoredImages,
        restoredCount: images.value.length,
        serverImagesCount: issue.images?.length || 0
    })

    if (!hasRestoredImages && issue.images && Array.isArray(issue.images)) {
        // טעינת תמונות מהשרת או מ-SQLite
        // loadIssueData = טרנספורמציית נתונים בלבד — ללא בדיקת רשת!
        // ההחלטה איזה URL להציג (שרת/מקומי) מתבצעת ב-getImageSrc() ברגע הרינדור
        const serverImages = issue.images.map((img) => {
            const imagePath = img.image_path || img.preview
            const isBase64 = imagePath && imagePath.startsWith('data:')
            const isLocalFile = fileStorageService.isLocalFile(imagePath)

            // cache-bust: רק לתמונות ערוכות (קובץ הוחלף באותו נתיב)
            // replace(' ', 'T') לתאימות Safari/iOS
            const isEdited = !!(Number(img.is_edited) || img.original_path)
            const updatedTs = img.updated_at
                ? new Date(img.updated_at.replace(' ', 'T')).getTime()
                : null
            const cacheBuster = (isEdited && updatedTs && !isNaN(updatedTs))
                ? `?t=${updatedTs}`
                : ''

            let previewUrl
            let localPath = null

            if (isBase64) {
                previewUrl = imagePath
            } else if (isLocalFile) {
                // נתיב מקומי (simpleai/...) — בונים display URL
                localPath = imagePath
                const displayUrl = fileStorageService.getDisplayUrlSync(imagePath) || ''
                previewUrl = displayUrl ? displayUrl + cacheBuster : ''
            } else {
                // נתיב שרת — בונים URL מלא + cache-bust לערוכות
                previewUrl = getImgUrl(imagePath) + cacheBuster
            }

            const originalPath = img.original_path
            let originalUrl = null
            let originalLocalPath = null

            if (originalPath) {
                if (originalPath.startsWith('data:')) {
                    originalUrl = originalPath
                } else if (fileStorageService.isLocalFile(originalPath)) {
                    originalLocalPath = originalPath
                    originalUrl = fileStorageService.getDisplayUrlSync(originalPath) || null
                } else {
                    originalUrl = getImgUrl(originalPath)
                }
            }


            return {
                uuid: img.uuid,
                id: img.id,
                display_order: img.display_order,
                localPath: localPath,
                originalLocalPath: originalLocalPath,
                basePreview: originalUrl || previewUrl,
                editedPreview: isEdited ? previewUrl : null,
                preview: previewUrl,
                caption: img.caption || img.description || '',
                isEdited: isEdited,
                deleted_at: img.deleted_at || null
            }
        })

        images.value = serverImages
        console.log('📥 [LOAD ISSUE DATA] ✅ Loaded', serverImages.length, 'images from server/SQLite')
    } else if (hasRestoredImages) {
        console.log('📥 [LOAD ISSUE DATA] ⏭️ Skipping - images already restored from memory store')
    }

    // טעינת תקנים (כולל מחוקים - נשמור אותם עם deleted_at)
    if (issue.standards && Array.isArray(issue.standards)) {
        selectedStandards.value = issue.standards.map(std => {
            // זיהוי נתיב מקומי מ-standard_image
            const stdImage = std.standard_image
            const isLocal = fileStorageService.isLocalFile(stdImage)

            // cache-bust לתמונות תקנים מהשרת
            const stdCacheBuster = std.updated_at ? `?t=${new Date(std.updated_at).getTime()}` : ''

            return {
                ...std,
                report_standard_id: std.id, // שמירת ID של הרשומה ב-issue_standards
                standard_uuid: std.standard_uuid || null, // UUID של התקן הגלובלי
                localPath: isLocal ? stdImage : (std.localPath || null),
                // להצגה: המרה ל-display URL אם קובץ מקומי, עם cache-bust לשרת
                standard_image: isLocal
                    ? (fileStorageService.getDisplayUrlSync(stdImage) || stdImage)
                    : (stdImage ? stdImage + stdCacheBuster : stdImage),
                deleted_at: std.deleted_at || null // שמירת מצב מחיקה
            }
        })
    }
}

// יחידות מידה
const unitOptions = computed(() => [
    // The stored value stays the original Hebrew string so existing records keep
    // matching; only the displayed label follows the active locale.
    { value: 'יחידה', title: t('units.unit') },
    { value: 'קומפ׳', title: t('units.set') },
    { value: 'מ"ר', title: t('units.sqm') },
    { value: 'מ"מ', title: t('units.mm') },
    { value: 'מ"א', title: t('units.linearMetre') },
    { value: 'ליטר', title: t('units.litre') },
    { value: 'ק"ג', title: t('units.kg') },
    { value: 'מ"ק', title: t('units.cbm') },
    { value: "אינצ'י", title: t('units.inch') },
    { value: 'טון', title: t('units.ton') },
])

// קטגוריות תקנים מהשרת
const standards = ref([])
const standardCategories = ref([])
const loadingStandards = ref(false)

// פתיחת דיאלוג תקנים - טעינה lazy (רק בפעם הראשונה)
const openStandardsDialog = async () => {
    showStandardsDialog.value = true
    // אם כבר נטענו - לא צריך לטעון שוב
    if (standards.value.length > 0) return
    await fetchStandards()
}

const openStandardPreview = (standard) => {
    previewStandard.value = standard
    previewStandardImageSrc.value = getImageSrc(standard.standard_image)
    showStandardPreviewDialog.value = true
}

const clearStandardPreview = () => {
    previewStandard.value = null
    previewStandardImageSrc.value = ''
}

// טעינת תקנים - כל הלוגיקה ב-SyncService
const fetchStandards = async () => {
    loadingStandards.value = true
    try {
        const result = await syncService.loadStandards()

        if (result.status && result.data && result.data.length > 0) {
            standards.value = result.data

            // קיבוץ לפי קטגוריות
            const categoriesMap = {}
            result.data.forEach(standard => {
                const catName = standard.category_name || t('common.noCategory')
                if (!categoriesMap[catName]) {
                    categoriesMap[catName] = {
                        id: standard.category_uuid || 'no-category',
                        name: catName,
                        subCategories: []
                    }
                }
                categoriesMap[catName].subCategories.push({
                    id: standard.id,
                    uuid: standard.uuid,
                    name: standard.name,
                    standard_image: standard.standard_image,
                    description: standard.description
                })
            })
            standardCategories.value = Object.values(categoriesMap)
        }
    } catch (err) {
        console.error('[AddIssue] Failed to fetch standards:', err)
        showSnackbar(t('common.loadStandardsError'), 'error')
    } finally {
        loadingStandards.value = false
    }
}

// חישוב מספור אוטומטי של התקלה (1.1)
// 3 מצבים:
// 1. עריכה: מחזירים מספר קיים מ-currentIssue
// 2. הוסף נוספת: מספר שמור + 1
// 3. יצירה רגילה: מספר מקסימלי מה-Store + 1
const issueNumber = computed(() => {
    // מצב 1: עריכה - שמירת מספר קיים
    if (isEditMode.value) {
        if (currentIssue.value?.issueNumber) {
            return currentIssue.value.issueNumber
        } else {
            // במצב עריכה אבל התקלה עדיין לא נטענה - נחזיר placeholder זמני
            return '...'
        }
    }

    // מצב 2: הוסף נוספת - מספר שמור + 1
    if (isAddingAnother.value && lastCategoryIssueCount.value > 0) {
        const catIdx = category_number.value
        const nextIssueIdx = lastCategoryIssueCount.value + 1
        const result = `${catIdx}.${nextIssueIdx}`
        return result
    }

    // מצב 3: יצירה רגילה - מספר מקסימלי + 1
    const catIdx = category_number.value || getCategoryIndex()
    const maxNumber = getMaxIssueNumber(category_name.value)
    const nextIssueIdx = maxNumber + 1
    const result = `${catIdx}.${nextIssueIdx}`
    return result
})

// חישוב מספור ליקויים (1.1.1, 1.1.2 וכו')
const defectNumbers = computed(() => {
    const baseNumber = issueNumber.value
    return activeDefects.value.map((_, index) => `${baseNumber}.${index + 1}`)
})

// =============================================
// getImageSrc — שכבת הצגה (Display Layer)
// =============================================
// נקודת ההחלטה היחידה: איזה URL להציג למשתמש
// הנתונים (localPath + preview) כבר נטענו דרך SyncService
// הפונקציה בוחרת את המקור הנכון בהתאם למצב הרשת
const getImageSrc = (image) => {
    if (!image) return ''

    // === אופליין + native: עדיפות לקובץ מקומי ===
    // preview עלול להצביע על URL שרת (מטעינה אונליין קודמת)
    // לכן תמיד מעדיפים localPath שנגיש גם ללא רשת
    if (!networkService.isConnected() && fileStorageService.isNative) {
        // string (standard_image) — כבר display URL או local path
        if (typeof image === 'string') {
            if (image.startsWith('data:')) return image
            if (fileStorageService.isLocalFile(image)) {
                return fileStorageService.getDisplayUrlSync(image) || ''
            }
            // כבר display URL (capacitor://) — החזר כמו שהוא
            if (image.startsWith('capacitor://') || image.startsWith('https://localhost')) return image
            return ''
        }
        // אובייקט (תמונת תקלה) — עדיפות ל-localPath
        const localPath = image.localPath || null
        if (localPath) {
            const url = fileStorageService.getDisplayUrlSync(localPath) || ''
            // cache-bust לתמונות ערוכות (אותו נתיב, תוכן שונה)
            if (url && image.isEdited) {
                const ts = image.editedPreview?.match(/[?&]t=(\d+)/)?.[1] || Date.now()
                return `${url}?t=${ts}`
            }
            return url
        }
        // אין קובץ מקומי — fallback ל-base64 או ריק
        if (image.preview?.startsWith('data:')) return image.preview
        return ''
    }

    // === אונליין / web: preview כמו שנבנה ב-loadIssueData ===
    // image יכול להיות אובייקט (תמונה רגילה עם .preview) או string (standard_image)
    const path = typeof image === 'string' ? image : image.preview
    if (!path) return ''
    if (path.startsWith('data:')) return path
    if (fileStorageService.isLocalFile(path)) {
        return fileStorageService.getDisplayUrlSync(path) || ''
    }
    return getImgUrl(path)
}

// סינון מקצועות לפי חיפוש
const filteredStandardCategories = computed(() => {
    if (!standardsSearchQuery.value) return standardCategories.value
    const query = standardsSearchQuery.value.toLowerCase()
    return standardCategories.value.filter(cat => cat.name.toLowerCase().includes(query))
})

// סינון תקנים לפי חיפוש
const filteredSubCategories = computed(() => {
    if (!selectedStandardCategory.value) return []
    if (!subStandardsSearchQuery.value) return selectedStandardCategory.value.subCategories
    const query = subStandardsSearchQuery.value.toLowerCase()
    return selectedStandardCategory.value.subCategories.filter(sub => sub.name.toLowerCase().includes(query))
})

// קטגוריות זמינות - מתוך קטגוריות הדוח הנוכחי (report_categories)
const availableCategories = computed(() => {
    return reportStore.reportCategories
        .filter(cat => !cat.deleted_at)
        .map((cat, index) => ({
            name: cat.name,
            icon: cat.icon || 'mdi-tag',
            uuid: cat.uuid,
            number: index + 1  // מספור לפי סדר הקטגוריות בדוח
        }))
})

// סינון קטגוריות לפי חיפוש
const filteredCategories = computed(() => {
    if (!categorySearchQuery.value) return availableCategories.value
    const query = categorySearchQuery.value.toLowerCase()
    return availableCategories.value.filter(cat => cat.name.toLowerCase().includes(query))
})

// Methods
const getCategoryIndex = () => {
    // שימוש ב-reportCategories לקביעת סדר קטגוריות (created_at ASC) - כמו ב-renumberIssues
    const categoriesWithIssues = new Set(reportStore.issues.map(i => i.category_name).filter(Boolean))

    if (reportStore.reportCategories && reportStore.reportCategories.length > 0) {
        // בניית רשימת שמות ייחודיים לפי סדר reportCategories
        const orderedNames = []
        reportStore.reportCategories.forEach(cat => {
            if (!orderedNames.includes(cat.name) && categoriesWithIssues.has(cat.name)) {
                orderedNames.push(cat.name)
            }
        })
        const index = orderedNames.indexOf(category_name.value)
        if (index !== -1) return index + 1
        // קטגוריה חדשה - בסוף הרשימה
        return orderedNames.length + 1
    }

    // fallback: סדר ראשון-הופעה
    const uniqueCategoryNames = [...new Set(reportStore.issues.map(i => i.category_name))]
    const index = uniqueCategoryNames.indexOf(category_name.value)
    const result = index === -1 ? uniqueCategoryNames.length + 1 : index + 1
    return result
}

// פונקציית עזר למציאת המספר הגבוה ביותר בקטגוריה
const getMaxIssueNumber = (categoryName) => {
    if (!categoryName) return 0

    // סינון לפי category_name או category_id (לתקלות ישנות שאין להן category_name)
    const categoryIssues = reportStore.issues.filter(i => {
        // אם יש category_name - נסנן לפיו
        if (i.category_name) {
            return i.category_name === categoryName
        }
        // אם אין category_name אבל יש category_id - נבדוק אם זה אותה קטגוריה
        if (i.category_id && category_id.value) {
            return i.category_id === category_id.value
        }
        return false
    })

    if (categoryIssues.length === 0) return 0


    // מציאת המספר הגבוה ביותר (לא רק length!)
    const maxNumber = Math.max(...categoryIssues.map(issue => {
        const parts = issue.issueNumber?.split('.') || ['0', '0']
        return parseInt(parts[1] || 0)
    }))

    return maxNumber
}

const addDefectField = () => {
    defects.value.push({
        uuid: generateUUID(),
        description: '',
        deleted_at: null
    })
}

/**
 * טעינת תגיות מהירות - מהמסד נתונים המקומי (SQLite) או מהשרת (Web)
 * מסננת תגיות לפי שם הקטגוריה הנוכחית — או לפי שם האזור אם הגענו מטאב "אזורים"
 */
const loadTags = async () => {
    try {
        const platform = Capacitor.getPlatform()
        const currentCategoryName = category_name.value
        // אם הגענו ממסך בחירת אזור - נסנן לפי area_name במקום category_name
        const isAreaSource = route.query.sourceType === 'area'
        const areaName = route.query.areaName || (isAreaSource ? currentCategoryName : null)

        if (platform === 'web') {
            // Web: טעינה מהשרת
            const response = await fetchApi('api/tags')
            if (response.status && response.data) {
                tags.value = response.data.filter(tag => {
                    if (!(tag.is_active == 1 || tag.is_active === true)) return false
                    if (isAreaSource) {
                        return !tag.area_name || tag.area_name.split(',').map(s => s.trim()).includes(areaName)
                    }
                    return !tag.category_name || tag.category_name === currentCategoryName
                })
                console.log('[AddIssue] Filtered tags from server:', tags.value)
            }
        } else {
            // Native: טעינה מ-SQLite
            await databaseService.ensureInitialized()
            let result
            if (isAreaSource) {
                result = await databaseService.db.query(
                    `SELECT * FROM tags 
                     WHERE is_active = 1 
                     AND deleted_at IS NULL 
                     ORDER BY name ASC`,
                    []
                )
                tags.value = (result.values || []).filter(tag =>
                    !tag.area_name || tag.area_name.split(',').map(s => s.trim()).includes(areaName)
                )
            } else {
                result = await databaseService.db.query(
                    `SELECT * FROM tags 
                     WHERE is_active = 1 
                     AND deleted_at IS NULL 
                     AND (category_name IS NULL OR category_name = ?)
                     ORDER BY name ASC`,
                    [currentCategoryName]
                )
                tags.value = result.values || []
            }
        }

        console.log('[AddIssue] Loaded tags - source:', isAreaSource ? 'area' : 'category', '- Count:', tags.value.length)
    } catch (error) {
        console.error('[AddIssue] Error loading tags:', error)
        // לא מציגים שגיאה למשתמש - תגיות הן תכונה אופציונלית
    }
}

/**
 * שימוש בתגית - מילוי אוטומטי של השדות
 */
const applyTag = (tag) => {
    // מילוי שם התקלה
    if (tag.issue_name) {
        name.value = tag.issue_name
    }

    // מילוי הליקוי בשדה הראשון
    if (tag.defect_text && activeDefects.value.length > 0) {
        activeDefects.value[0].description = tag.defect_text
    }

    // מילוי המלצה
    if (tag.recommendation_text) {
        form.value.recommendation = tag.recommendation_text
    }

    // מילוי תקן בכתיבה עצמאית
    if (tag.custom_standard_text) {
        form.value.custom_standard = tag.custom_standard_text
    }

    showSnackbar(t('issue.tagApplied'), 'success')
}

/**
 * מחיקה רכה של ליקוי - Soft Delete
 */
const removeDefectField = (index) => {
    const defectToRemove = activeDefects.value[index]

    if (!defectToRemove) return

    // מקרה 1: ליקוי זמני (חדש לגמרי, אין לו id מהשרת) - מחיקה פיזית
    if (!defectToRemove.id) {
        const originalIndex = defects.value.findIndex(d => d.uuid === defectToRemove.uuid)
        defects.value.splice(originalIndex, 1)
        showSnackbar(t('issue.defectRemoved'), 'success')
        return
    }

    // מקרה 2: ליקוי קיים (נשמר בשרת/מכשיר) - מחיקה רכה
    if (!defectToRemove.deleted_at) {
        defectToRemove.deleted_at = new Date().toISOString()
        showSnackbar(t('issue.defectMarkedForDeletion'), 'success')
    }
}

const openCamera = async () => {
    if (Capacitor.isNativePlatform()) {
        // Ask for a position while the camera is open, so stamping the photo
        // costs no extra wait once the shot is taken.
        const locationPromise = getCaptureLocation()
        try {
            const photo = await Camera.getPhoto({
                quality: 75,
                // הגבלת מימדים ע"י Capacitor — חוסך כיווץ נוסף בשרת ומקטין משקל
                width: 1200,
                height: 1200,
                preserveAspectRatio: true,
                allowEditing: false,
                resultType: CameraResultType.Base64,
                source: CameraSource.Camera,
                direction: CameraDirection.Rear,
                // שמירה לגלריית המכשיר (iOS: Photos, Android: MediaStore/DCIM)
                saveToGallery: true,
            })
            const imageUuid = generateUUID()
            const takenAt = new Date()
            const location = await locationPromise
            const base64 = await stampPhoto(
                `data:image/jpeg;base64,${photo.base64String}`,
                { lat: location?.lat, lng: location?.lng, takenAt },
            )
            let localPath = null
            let displayUrl = base64

            localPath = await fileStorageService.saveImage(base64, 'issues', `${imageUuid}.jpg`)
            if (localPath) {
                displayUrl = fileStorageService.getDisplayUrlSync(localPath) || base64
            }

            images.value.push({
                uuid: imageUuid,
                file: null,
                localPath: localPath,
                basePreview: displayUrl,
                editedPreview: null,
                preview: displayUrl,
                caption: '',
                isEdited: false,
                deleted_at: null,
                captured_lat: location?.lat ?? null,
                captured_lng: location?.lng ?? null,
                captured_at: takenAt.toISOString(),
            })
        } catch (error) {
            if (error?.message !== 'User cancelled photos app') {
                console.error('Camera error:', error)
                showSnackbar(t('common.cameraError'), 'error')
            }
        }
    } else {
        cameraInput.value?.click()
    }
}

const openGallery = () => {
    imageInput.value?.click()
}

const handleImageUpload = async (event, { fromCamera = false } = {}) => {
    const files = event.target.files
    if (!files) return

    // Only a photo taken right now is stamped: for one picked from the gallery
    // the current position says nothing about where the shot was taken.
    const location = fromCamera ? await getCaptureLocation() : null

    // כיווץ כל התמונות במקביל
    for (const file of Array.from(files)) {
        try {
            // כיווץ התמונה לפני העלאה — מותאם ליעד השרת (1200/0.75)
            // כך השרת יכול לדלג על GD לחלוטין (חיסכון משמעותי בזמן CPU תחת עומס)
            const rawBase64 = await compressImage(file, {
                maxWidth: 1200,
                maxHeight: 1200,
                quality: 0.75,
                mimeType: 'image/jpeg'
            })

            const takenAt = fromCamera ? new Date() : null
            const compressedBase64 = fromCamera
                ? await stampPhoto(rawBase64, { lat: location?.lat, lng: location?.lng, takenAt })
                : rawBase64

            const imageUuid = generateUUID()
            let localPath = null
            let displayUrl = compressedBase64 // default: base64 (web)

            // Native: שמירה כקובץ פיזי + קבלת URL להצגה
            if (Capacitor.isNativePlatform()) {
                localPath = await fileStorageService.saveImage(
                    compressedBase64, 'issues', `${imageUuid}.jpg`
                )
                if (localPath) {
                    displayUrl = fileStorageService.getDisplayUrlSync(localPath) || compressedBase64
                }
            }

            const newImage = {
                uuid: imageUuid,
                file: file,
                localPath: localPath,
                basePreview: displayUrl,
                editedPreview: null,
                preview: displayUrl,
                caption: '',
                isEdited: false,
                deleted_at: null,
                captured_lat: location?.lat ?? null,
                captured_lng: location?.lng ?? null,
                captured_at: takenAt ? takenAt.toISOString() : null
            }
            images.value.push(newImage)
        } catch (error) {
            console.error('📸 handleImageUpload - compression failed for file:', file.name, error)
            showSnackbar(t('common.imageCompressError'), 'error')
        }
    }

    // Reset input value to allow selecting files again
    event.target.value = ''
}

/**
 * מחיקה רכה של תמונה - Soft Delete
 * @param {string} uuid - ה-UUID של התמונה (לא index! - למניעת index mismatch עם filtered array)
 */
const removeImage = (uuid) => {
    const realIndex = images.value.findIndex(img => img.uuid === uuid)
    if (realIndex === -1) {
        console.error('🗑️ [REMOVE IMAGE] ❌ Image not found:', uuid)
        showSnackbar(t('image.notFound'), 'error')
        return
    }

    const image = images.value[realIndex]

    // מקרה 1: תמונה זמנית (base64 או קובץ מקומי בלבד, לא נשמרה בשרת) - מחיקה פיזית
    if (!image.id && (image.preview?.startsWith('data:') || image.localPath)) {
        // מחיקת קבצים מקומיים (native)
        if (image.localPath) {
            fileStorageService.deleteImage(image.localPath)
            if (image.originalLocalPath) {
                fileStorageService.deleteImage(image.originalLocalPath)
            }
        }
        images.value.splice(realIndex, 1)
        console.log('🗑️ [REMOVE IMAGE] ✅ Temp image removed (physical delete)')
        showSnackbar(t('image.removed'), 'success')
        return
    }

    // מקרה 2: תמונה קיימת (נשמרה בשרת/מכשיר) - מחיקה רכה
    if (!image.deleted_at) {
        image.deleted_at = new Date().toISOString()
        console.log('🗑️ [REMOVE IMAGE] ✅ Existing image soft-deleted:', { uuid: image.uuid, id: image.id })
        showSnackbar(t('image.markedForDeletion'), 'success')
    }
}

// Image Editor Functions
/**
 * ממיר URL של תמונה ל-base64 כדי למנוע CORS tainted canvas error
 */
const urlToBase64 = async (url) => {
    if (!url || url.startsWith('data:')) return url
    try {
        const response = await fetch(url, { mode: 'cors', credentials: 'omit' })
        const blob = await response.blob()
        return new Promise((resolve, reject) => {
            const reader = new FileReader()
            reader.onload = () => resolve(reader.result)
            reader.onerror = reject
            reader.readAsDataURL(blob)
        })
    } catch (err) {
        console.warn('[AddIssue] urlToBase64 failed, using original URL:', err)
        return url
    }
}

const openImageEditor = async (uuid, mode, useEdited = false) => {
    console.log('🎨 [OPEN EDITOR] uuid:', uuid, 'mode:', mode, 'useEdited:', useEdited)

    const realIndex = images.value.findIndex(img => img.uuid === uuid)
    if (realIndex === -1) {
        console.error('🎨 [OPEN EDITOR] Image not found:', uuid)
        return
    }

    const image = images.value[realIndex]
    image.lastEditMode = mode

    // בחירת מקור התמונה לעריכה:
    // useEdited=false → עריכה מהמקור הנקי (basePreview)
    // useEdited=true  → עריכה על גבי הגרסה הערוכה הנוכחית (editedPreview)
    let imageToEdit = useEdited
        ? (image.editedPreview || image.preview || image.basePreview)
        : (image.basePreview || image.preview)

    // Native: אם יש קובץ מקומי — קוראים base64 מהקובץ (לא מה-display URL)
    if (Capacitor.isNativePlatform()) {
        const filePath = useEdited
            ? image.localPath                           // קובץ ערוך
            : (image.originalLocalPath || image.localPath)  // קובץ מקורי
        if (filePath) {
            const base64FromFile = await fileStorageService.readAsBase64(filePath)
            if (base64FromFile) {
                imageToEdit = base64FromFile
            }
        }
    }

    // המרת URL ל-base64 אם צריך
    // מעדכנים basePreview רק כשעורכים מהמקור — אסור לדרוס עם הגרסה הערוכה!
    if (imageToEdit && !imageToEdit.startsWith('data:')) {
        imageToEdit = await urlToBase64(imageToEdit)
        if (!useEdited && (!image.basePreview || !image.basePreview.startsWith('data:'))) {
            image.basePreview = imageToEdit
        }
    }

    // שמירת הכל בזיכרון (RAM) - ללא sessionStorage!
    imageEditorStore.saveBeforeEdit({
        images: JSON.parse(JSON.stringify(images.value)),  // deep copy
        formData: {
            name: name.value,
            form: { ...form.value },
            defects: [...defects.value],
            selectedStandards: [...selectedStandards.value],
            category_id: category_id.value,
            category_uuid: category_uuid.value,
            category_name: category_name.value,
            category_icon: category_icon.value,
            category_number: category_number.value,
            currentIssue: currentIssue.value  // שמירת currentIssue לצורך UUID בשמירה
        },
        editingUuid: image.uuid,
        imageToEdit: imageToEdit
    })

    console.log('🎨 [OPEN EDITOR] State saved to memory. Navigating...')

    router.push({
        name: 'ImageEditor',
        query: {
            mode: mode,
            index: realIndex,
            imageUuid: image.uuid,
            reportId: report_id.value,
            issueId: issue_id.value || ''
        }
    })
}

/**
 * שחזור מצב מ-imageEditorStore (נקרא אחרי שהתמונות נטענו)
 * מטפל בשני מקרים:
 * 1. המשתמש שמר עריכה → editedImageResult קיים → מעדכנים את התמונה
 * 2. המשתמש ביטל → editedImageResult ריק → התמונות כבר שוחזרו ב-restoreFromMemoryStore
 */
const applyEditedImageIfExists = async () => {
    const stored = imageEditorStore.getStoredState()

    // אין תוצאת עריכה = ביטול או כניסה רגילה
    if (!stored.editedImageResult) return

    const editedImage = stored.editedImageResult
    const uuid = stored.editingUuid

    console.log('🎨 [APPLY EDIT] Applying edited image for UUID:', uuid)

    // מציאת התמונה לפי UUID
    const targetImage = images.value.find(img => img.uuid === uuid)

    if (targetImage) {
        // Native: שמירת קבצים (מקור + ערוך) — ללא base64 לשרת
        if (Capacitor.isNativePlatform() && editedImage.startsWith('data:')) {
            // === שמירת המקור כקובץ מקומי ===
            // שני מקרים: (1) יש קובץ מקומי → העתקה (2) תמונת שרת / אין קובץ → שמירה מהמקור שנטען לעורך
            if (!targetImage.originalLocalPath) {
                const origPath = fileStorageService.getIssuePath(uuid, true)
                let origSaved = false

                // ניסיון 1: העתקת קובץ מקומי קיים (הכי מהיר — ללא המרה)
                if (targetImage.localPath) {
                    origSaved = await fileStorageService.copyImage(targetImage.localPath, origPath)
                    if (!origSaved) {
                        console.warn('🎨 [APPLY EDIT] copyImage failed, trying saveImage fallback')
                    }
                }

                // ניסיון 2: שמירה מהמקור שנטען לעורך (תמונת שרת או copy שנכשל)
                if (!origSaved && stored.imageToEdit) {
                    const savedPath = await fileStorageService.saveImage(
                        stored.imageToEdit, 'issues', `original_${uuid}.jpg`
                    )
                    origSaved = !!savedPath
                }

                if (origSaved) {
                    targetImage.originalLocalPath = origPath
                    console.log('🎨 [APPLY EDIT] ✅ Original saved:', origPath)
                } else {
                    console.error('🎨 [APPLY EDIT] ❌ Failed to save original for:', uuid)
                }
            }

            // === שמירת הגרסה הערוכה כקובץ (עם דחיסה) ===
            const compressedEditedImage = await compressBase64Image(editedImage, {
                maxWidth: 1200,
                maxHeight: 1200,
                quality: 0.75,
                mimeType: 'image/jpeg'
            })
            const editedPath = await fileStorageService.saveImage(
                compressedEditedImage, 'issues', `${uuid}.jpg`
            )
            if (editedPath) {
                targetImage.localPath = editedPath
                const displayUrl = fileStorageService.getDisplayUrlSync(editedPath) || compressedEditedImage

                // cache-bust: אותו נתיב קובץ — הדפדפן יכול לשמור cache של הישן
                const timestamp = Date.now()
                const bustedUrl = (displayUrl && !displayUrl.startsWith('data:'))
                    ? `${displayUrl}?t=${timestamp}`
                    : displayUrl

                targetImage.editedPreview = bustedUrl
                targetImage.preview = bustedUrl
                targetImage.isEdited = true

                // עדכון basePreview לנתיב המקור כדי שעריכה חוזרת תציג את הגרסה הנקייה
                if (targetImage.originalLocalPath) {
                    const originalDisplayUrl = fileStorageService.getDisplayUrlSync(targetImage.originalLocalPath)
                    if (originalDisplayUrl) {
                        targetImage.basePreview = originalDisplayUrl
                    }
                }

                console.log('🎨 [APPLY EDIT] ✅ Saved edited image to file:', editedPath)
                imageEditorStore.clearStore()
                _scrollToImageUuid.value = uuid
                return
            }
        }

        // Web / fallback: דחיסה ושמירה כ-base64 ב-memory
        const compressedEdit = await compressBase64Image(editedImage, {
            maxWidth: 1200,
            maxHeight: 1200,
            quality: 0.75,
            mimeType: 'image/jpeg'
        })
        targetImage.editedPreview = compressedEdit
        targetImage.preview = compressedEdit
        targetImage.isEdited = true
        console.log('🎨 [APPLY EDIT] ✅ Image compressed and updated:', uuid)
    } else {
        console.error('🎨 [APPLY EDIT] ❌ Image not found:', uuid,
            'Available:', images.value.map(img => img.uuid))
    }

    // ניקוי ה-store
    imageEditorStore.clearStore()
    _scrollToImageUuid.value = uuid
}

/**
 * שחזור מצב מ-imageEditorStore (נקרא ב-onMounted)
 * משחזר טופס + תמונות מהזיכרון
 * @returns {boolean} האם שוחזר מצב
 */
const restoreFromMemoryStore = async () => {
    if (!imageEditorStore.hasStoredState()) return false

    const stored = imageEditorStore.getStoredState()
    console.log('🔄 [RESTORE] Restoring from memory store')

    // שחזור נתוני טופס
    if (stored.formData) {
        name.value = stored.formData.name || ''
        form.value = stored.formData.form || form.value
        defects.value = stored.formData.defects || defects.value
        selectedStandards.value = stored.formData.selectedStandards || []
        category_id.value = stored.formData.category_id || ''
        category_uuid.value = stored.formData.category_uuid || ''
        category_name.value = stored.formData.category_name || ''
        category_icon.value = stored.formData.category_icon || ''
        category_number.value = stored.formData.category_number || ''
        // שחזור currentIssue כדי ש-prepareIssueData יוכל לקרוא את ה-UUID בעת שמירה
        if (stored.formData.currentIssue) {
            currentIssue.value = stored.formData.currentIssue
        }
    }

    // שחזור תמונות - הכל מהזיכרון, כולל base64!
    if (stored.images) {
        images.value = stored.images.map(img => ({
            ...img,
            basePreview: img.basePreview || img.preview,
            editedPreview: img.isEdited ? img.preview : null,
            preview: img.preview,
        }))
        console.log('🔄 [RESTORE] ✅ Restored', images.value.length, 'images from memory')
    }

    // אם יש תוצאת עריכה - מחילים אותה
    if (stored.editedImageResult) {
        await applyEditedImageIfExists()
    } else {
        // ביטול - ניקוי ה-store (התמונות כבר שוחזרו)
        console.log('🔄 [RESTORE] User cancelled edit, images restored as-is')
        imageEditorStore.clearStore()
    }

    return true
}

const uploadDriveImage = () => {
    driveImageInput.value?.click()
}

const handleStandardImageUpload = async (event) => {
    const files = event.target.files
    if (!files) return

    // כיווץ כל התמונות במקביל
    for (const file of Array.from(files)) {
        try {
            // כיווץ התמונה לפני העלאה — מותאם ליעד השרת (1200/0.75)
            const compressedBase64 = await compressImage(file, {
                maxWidth: 1200,
                maxHeight: 1200,
                quality: 0.75,
                mimeType: 'image/jpeg'
            })

            const standardUuid = generateUUID()
            let standardImage = compressedBase64
            let localPath = null

            // Native: שמירה כקובץ פיזי
            if (Capacitor.isNativePlatform()) {
                localPath = await fileStorageService.saveImage(
                    compressedBase64, 'standards', `${standardUuid}.jpg`
                )
                if (localPath) {
                    standardImage = fileStorageService.getDisplayUrlSync(localPath) || compressedBase64
                }
            }

            const standard = {
                uuid: standardUuid,
                standard_uuid: null,
                file: file,
                localPath: localPath,
                standard_image: standardImage,
                category_name: 'Drive',
                name: file.name
            }
            selectedStandards.value.push(standard)
        } catch (error) {
            console.error('Error compressing standard image:', error)
            showSnackbar(t('standard.imageCompressError'), 'error')
        }
    }

    // Reset input value to allow selecting files again
    event.target.value = ''
}

const selectStandardCategory = (category) => {
    selectedStandardCategory.value = category
    subStandardsSearchQuery.value = '' // איפוס חיפוש תקנים
}

const openCategoryDialog = () => {
    showCategoryDialog.value = true
    categorySearchQuery.value = ''
}

const selectCategory = async (category) => {
    // עדכון נתוני הקטגוריה ב-refs
    category_id.value = category.uuid || ''
    category_uuid.value = category.uuid || ''
    category_name.value = category.name
    category_icon.value = category.icon || 'mdi-tag'
    category_number.value = category.number || getCategoryIndex()

    // סגירת הדיאלוג
    showCategoryDialog.value = false

    // במצב עריכה - שמירת עדכון הקטגוריה בשרת/מכשיר
    if (isEditMode.value && currentIssue.value?.uuid) {
        try {
            const issueData = prepareIssueData()
            await reportStore.updateIssue(issue_id.value, issueData)
            showSnackbar(t('issue.add.categoryAssigned', 'קטגוריה עודכנה בהצלחה'), 'success')
        } catch (error) {
            console.error('[AddIssue] Failed to update category:', error)
            showSnackbar(t('issue.add.categoryAssignError', 'שגיאה בעדכון הקטגוריה'), 'error')
        }
    } else {
        showSnackbar(t('issue.add.categoryAssigned', 'קטגוריה שויכה בהצלחה'), 'success')
    }
}

const addStandardToIssue = async (subCategory) => {
    // בדיקה אם התקן כבר קיים ברשימה (לפי UUID של התקן הגלובלי)
    // UUID מאפשר זיהוי אחיד גם באונליין וגם באופליין
    const alreadyExists = selectedStandards.value.some(std =>
        !std.deleted_at && std.standard_uuid === subCategory.uuid
    )

    if (alreadyExists) {
        showSnackbar(t('standard.alreadyAdded'), 'warning')
        return
    }

    // קביעת תמונת התקן — שימוש בנתיב הקיים (קובץ מקומי / URL שרת)
    const standardUuid = generateUUID()
    let standardImage = subCategory.standard_image || ''
    let localPath = null

    if (Capacitor.isNativePlatform() && fileStorageService.isLocalFile(subCategory.standard_image)) {
        // Native: התמונה כבר שמורה מקומית מהסנכרון — משתמשים בנתיב ישירות
        localPath = subCategory.standard_image
        standardImage = fileStorageService.getDisplayUrlSync(localPath) || subCategory.standard_image
    } else if (Capacitor.isNativePlatform() && !subCategory.standard_image) {
        // Native: אין תמונה — ממשיכים בלי
        standardImage = ''
    } else if (subCategory.standard_image && !networkService.isConnected()) {
        // אופליין + URL שרת — לא ניתן לטעון, ממשיכים בלי תמונה
        standardImage = ''
    }
    // אונליין + URL שרת — משתמשים בנתיב כמו שהוא (getImageSrc יטפל)

    const standard = {
        uuid: standardUuid,
        standard_uuid: subCategory.uuid, // UUID של התקן הגלובלי - חשוב למניעת כפילויות!
        name: subCategory.name,
        category_name: selectedStandardCategory.value.name,
        localPath: localPath,
        standard_image: standardImage,
        description: subCategory.description
    }
    selectedStandards.value.push(standard)
    showSnackbar(t('common.standardAdded'), 'success')
}

/**
 * מחיקה רכה של תקן - Soft Delete
 * 
 * תהליך המחיקה:
 * 1. תקנים קיימים (עם UUID) - נסמנים עם deleted_at
 * 2. תקנים זמניים (ללא UUID) - נמחקים לגמרי מהמערך
 * 
 * סנכרון:
 * - תקנים מחוקים נשלחים לשרת/מכשיר עם deleted_at
 * - מונע מצב שבו מכשיר חושב שתקן מחוק הוא חדש
 * - שומר היסטוריה של מחיקות לסנכרון נכון
 */
const removeStandard = (standard) => {
    // מקרה 1: תקן זמני (נוצר עכשיו ועדיין לא נשמר) - מחיקה פיזית
    if (!standard.uuid && standard.standard_image?.startsWith('data:')) {
        const index = selectedStandards.value.findIndex(s => s === standard)
        if (index > -1) {
            selectedStandards.value.splice(index, 1)
        }
        showSnackbar(t('standard.removed'), 'success')
        return
    }

    // מקרה 2: תקן קיים (נשמר כבר בשרת/מכשיר) - מחיקה רכה
    if (!standard.deleted_at) {
        standard.deleted_at = new Date().toISOString()
        showSnackbar(t('standard.markedForDeletion'), 'success')
    }
    // התקן נשאר במערך עם deleted_at ולא מוצג בUI (מסונן ב-template)
}

const openAIDialog = () => {
    showAIDialog.value = true
}

const applyAiResult = ({ defect, recommendation, location, custom_standard }) => {
    if (activeDefects.value.length === 0) {
        defects.value.push({
            uuid: generateUUID(),
            description: '',
            deleted_at: null
        })
    }

    if (defect) {
        activeDefects.value[0].description = defect
    }

    if (recommendation) {
        form.value.recommendation = recommendation
    }

    if (location) {
        form.value.location = location
    }

    if (custom_standard) {
        form.value.custom_standard = custom_standard
    } else {
        // The model is told never to invent a standard, so an empty one is a
        // real answer rather than a failure — but it used to pass silently and
        // look like the field had simply been missed.
        showSnackbar(t('issue.add.aiNoStandard'), 'info')
    }
}

// פונקציית עזר לוולידציה
const validateIssue = () => {
    // אין וולידציות כרגע - כל השדות אופציונליים
    return true
}
const prepareIssueData = () => {
    const data = {
        ...(isEditMode.value && currentIssue.value?.uuid && { uuid: currentIssue.value.uuid }),
        report_uuid: reportStore.currentReport?.uuid,
        report_id: report_id.value,
        category_name: category_name.value,
        category_icon: category_icon.value,
        name: name.value,
        defects: defects.value.map(d => ({
            uuid: d.uuid,
            description: d.description,
            deleted_at: d.deleted_at || null
        })),
        ...form.value,

        // שליחת כל התמונות (כולל קיימות) כדי שכותרות מעודכנות יגיעו לשרת.
        // השרת מעדכן רק caption ו-deleted_at לתמונות קיימות, ומוסיף רק חדשות שיש להן data.
        images: images.value
            .map((img, index) => {
                const isNewBase64 = img.preview && img.preview.startsWith('data:')
                const hasLocalFile = !!img.localPath
                const hasOriginalBase64 = img.isEdited && img.basePreview && img.basePreview.startsWith('data:')
                const hasOriginalUrl = img.isEdited && img.basePreview && !img.basePreview.startsWith('data:')

                return {
                    uuid: img.uuid,
                    id: img.id || undefined,
                    localPath: img.localPath || null,
                    originalLocalPath: img.originalLocalPath || null,
                    data: (isNewBase64 && !hasLocalFile) ? img.preview : null,
                    original_data: (hasOriginalBase64 && !img.originalLocalPath) ? img.basePreview : null,
                    original_path: img.originalLocalPath || (hasOriginalUrl ? img.basePreview : null),
                    image_path: hasLocalFile ? img.localPath : (!isNewBase64 ? img.preview : null),
                    preview: img.preview,
                    is_edited: img.isEdited ? 1 : 0,
                    caption: img.caption || '',
                    display_order: img.display_order ?? index,
                    deleted_at: img.deleted_at || null
                }
            }),
        standards: selectedStandards.value.map(std => ({
            uuid: std.uuid,
            standard_uuid: std.standard_uuid || null,
            localPath: std.localPath || null,
            standard_image: std.standard_image,
            global_standard_id: std.global_standard_id || null,
            report_standard_id: std.report_standard_id || null,
            deleted_at: std.deleted_at || null
        })),
        deleted_standard_ids: selectedStandards.value
            .filter(std => std.deleted_at && std.report_standard_id)
            .map(std => std.report_standard_id)
    }

    console.log('💾 [PREPARE ISSUE DATA]', {
        images: data.images.length,
        editMode: isEditMode.value,
        uuid: data.uuid || 'new'
    })

    return data
}

const saveIssue = async () => {
    if (!validateIssue()) return

    // מניעת שמירה כפולה
    if (isSaving.value) {
        return
    }

    isSaving.value = true

    try {
        const issueData = prepareIssueData()

        if (isEditMode.value) {
            await reportStore.updateIssue(issue_id.value, issueData)
        } else {
            await reportStore.addIssue(issueData)
        }

        // ניקוי currentCategory אחרי שמירה מוצלחת
        reportStore.clearCurrentCategory()
        router.push({
            name: 'ReportManagement',
            params: { reportId: report_id.value }
        })
    } catch (error) {
        console.error('Error saving issue:', error)
        showSnackbar(t('issue.saveError'), 'error')
    } finally {
        isSaving.value = false
    }
}

const saveAndAddAnother = async () => {
    if (!validateIssue()) return

    // מניעת שמירה כפולה (למקרה של double-click)
    if (isSaving.value) {
        return
    }

    isSaving.value = true

    try {

        const wasInEditMode = isEditMode.value
        const savedCategory = {
            id: category_id.value,
            uuid: category_uuid.value,
            name: category_name.value,
            icon: category_icon.value,
            number: category_number.value
        }
        console.log('  savedCategory:', savedCategory)

        // שלב 1: שמירה/עדכון
        const issueData = prepareIssueData()
        if (wasInEditMode && issue_id.value) {
            await reportStore.updateIssue(issue_id.value, issueData)
            // במצב עריכה - רק בפעם הראשונה נחשב את המספר הגבוה ביותר
            if (lastCategoryIssueCount.value === 0) {
                lastCategoryIssueCount.value = getMaxIssueNumber(savedCategory.name)
            }
            // אחרת - המספר כבר שמור, לא משנים
        } else {

            // שמירת המספר הנוכחי לפני השמירה
            const currentIssueNumber = issueNumber.value

            await reportStore.addIssue(issueData)

            // חילוץ המספר מה-issueNumber (למשל "1.14" -> 14)
            const parts = currentIssueNumber.split('.')
            const issueNumberInCategory = parseInt(parts[1] || 0)
            lastCategoryIssueCount.value = issueNumberInCategory
        }

        // שלב 2: איפוס טופס והגדרת מצב "הוסף נוספת"
        currentIssue.value = null
        isAddingAnother.value = true
        resetForm()

        // שלב 3: שחזור קטגוריה
        if (savedCategory.name) {
            category_id.value = savedCategory.id
            category_uuid.value = savedCategory.uuid
            category_name.value = savedCategory.name
            category_icon.value = savedCategory.icon
            category_number.value = savedCategory.number
        }

        // שלב 4: מילוי אוטומטי של שם התקלה
        await nextTick()
        name.value = t('issue.defaultName', { number: issueNumber.value })

        window.scrollTo({ top: 0, behavior: 'smooth' })
        showSnackbar(t('issue.savedAddAnother'), 'success')
    } catch (error) {
        console.error('❌ [saveAndAddAnother] Error saving issue:', error)
        showSnackbar(t('issue.saveError'), 'error')
    } finally {
        isSaving.value = false
    }
}

const resetForm = () => {
    name.value = ''
    form.value = {
        recommendation: '',
        location: '',
        custom_standard: '',
        has_cost: false,
        price_per_unit: 0,
        quantity: 1,
        unit: 'יחידה',
        status: 'not-display',
        control_status: 'not-display',
        assigned_user_id: null
    }
    defects.value = [{ uuid: generateUUID(), description: '', deleted_at: null }]
    images.value = []
    selectedStandards.value = []
    currentIssue.value = null
    // אל תאפס את isAddingAnother כאן - זה יאופס רק ב-goBack או onUnmounted
}

const loadOrganizationMembers = async () => {
    if (!authStore.canViewAllIssues) return

    membersLoading.value = true
    try {
        const response = await fetchApi('api/organization/members/assignable', { method: 'GET' })
        organizationMembers.value = response.status && Array.isArray(response.data)
            ? response.data.map(member => ({ ...member, id: Number(member.id) }))
            : []
    } catch (error) {
        console.error('Error loading assignable organization members:', error)
        organizationMembers.value = []
    } finally {
        membersLoading.value = false
    }
}

const resendAssignmentNotification = async () => {
    if (!canResendAssignment.value) return

    isResendingAssignment.value = true
    try {
        const issueIdentifier = currentIssue.value?.uuid || issue_id.value
        const response = await fetchApi(
            `api/issues/${issueIdentifier}/assignment-notification/resend`,
            { method: 'POST' }
        )

        if (!response.status) {
            throw new Error(response.message || 'Failed to resend assignment notification')
        }

        currentIssue.value.assignment_email_queued_at = new Date().toISOString()
        currentIssue.value.assignment_email_sent_at = null
        showSnackbar(t('issue.add.assignmentNotificationResent'), 'success')
    } catch (error) {
        console.error('Error resending assignment notification:', error)
        showSnackbar(t('issue.add.assignmentNotificationResendError'), 'error')
    } finally {
        isResendingAssignment.value = false
    }
}

const goBack = () => {
    // איפוס ה-flag
    isAddingAnother.value = false
    lastCategoryIssueCount.value = 0

    // ניקוי currentCategory כשחוזרים לדוח
    reportStore.clearCurrentCategory()

    // report_id מה-route הוא תמיד UUID (לאחר השינוי)
    router.push({
        name: 'ReportManagement',
        params: { reportId: report_id.value }
    })
}

// טעינת תקלה קיימת במצב עריכה
const loadIssue = async () => {
    if (!issue_id.value) {
        return
    }

    try {
        // חיפוש לפי UUID או ID - תומך ב-UUID כי הוא תמיד זמין
        const issue = reportStore.issues.find(i =>
            i.uuid === issue_id.value || i.id == issue_id.value
        )

        if (issue) {
            // ב-native היברידי:
            //   אופליין → SQLite הוא מקור האמת (נתיבי קבצים מקומיים)
            //   אונליין → השרת מקור האמת, אך תמיד ממזגים נתונים מקומיים מ-SQLite:
            //     • תמונה שזה עתה נשמרה והעלאתה לשרת עדיין רצה ברקע — קיימת רק ב-SQLite,
            //       או שהשרת החזיר רשומת placeholder ללא image_path (הקובץ הבינארי טרם הגיע).
            //       בלי המיזוג התמונה לא מוצגת עד יציאה+כניסה מחדש לתקלה.
            //     • לעולם לא דורסים/מסירים תמונות שרת קיימות (מונע רגרסיית slim-sync).
            if (Capacitor.isNativePlatform()) {
                const isOnline = await syncService.isConnectedToNetwork()
                const storeImages = Array.isArray(issue.images) ? issue.images : []
                const storeStandards = Array.isArray(issue.standards) ? issue.standards : []
                const storeImagesCount = storeImages.length
                const storeStandardsCount = storeStandards.length

                const fullData = await syncService.getIssueImagesForEdit(issue.uuid)
                const sqliteImages = (fullData.status && Array.isArray(fullData.images)) ? fullData.images : []
                const sqliteStandards = (fullData.status && Array.isArray(fullData.standards)) ? fullData.standards : []

                if (!isOnline) {
                    // אופליין → קבצים מקומיים בלבד
                    console.log(`[loadIssue] native offline → SQLite (${sqliteImages.length} images)`)
                    issue.images = sqliteImages
                    issue.standards = sqliteStandards
                } else {
                    // אונליין → מיזוג: השרת בסיס, השלמה מקומית מ-SQLite
                    if (storeImagesCount === 0) {
                        issue.images = sqliteImages
                    } else {
                        const sqliteImgByUuid = new Map(sqliteImages.filter(i => i && i.uuid).map(i => [i.uuid, i]))
                        // השלמת נתיב חסר מהקובץ המקומי
                        const merged = storeImages.map(img => {
                            const hasServerPath = img.image_path || img.preview
                            if (!hasServerPath) {
                                const local = sqliteImgByUuid.get(img.uuid)
                                if (local && local.image_path) {
                                    return {
                                        ...img,
                                        image_path: local.image_path,
                                        original_path: img.original_path || local.original_path || null,
                                    }
                                }
                            }
                            return img
                        })
                        // הוספת תמונות שקיימות רק מקומית (טרם סונכרנו לשרת)
                        const storeImgUuids = new Set(storeImages.filter(i => i && i.uuid).map(i => i.uuid))
                        for (const local of sqliteImages) {
                            if (local && local.uuid && !storeImgUuids.has(local.uuid)) merged.push(local)
                        }
                        issue.images = merged
                    }

                    if (storeStandardsCount === 0) {
                        issue.standards = sqliteStandards
                    } else {
                        const storeStdUuids = new Set(storeStandards.filter(s => s && s.uuid).map(s => s.uuid))
                        const mergedStds = [...storeStandards]
                        for (const local of sqliteStandards) {
                            if (local && local.uuid && !storeStdUuids.has(local.uuid)) mergedStds.push(local)
                        }
                        issue.standards = mergedStds
                    }
                    console.log(`[loadIssue] native online merge → ${issue.images.length} images, ${issue.standards.length} standards`)
                }
            }
            // שימוש בפונקציה המשותפת לטעינת נתונים
            loadIssueData(issue)
        }
    } catch (error) {
        console.error('Error loading issue:', error)
    }
}

// Lifecycle
onMounted(async () => {
    console.log('🏁 [ON MOUNTED] Component mounted')

    // Setup back button
    setBackButton(true, goBack)

    await loadOrganizationMembers()

    // אתחול FileStorageService (יצירת תיקיות + cache display URL base)
    if (Capacitor.isNativePlatform()) {
        await fileStorageService.initialize()
    }

    // שחזור מ-imageEditorStore (חוזרים מ-ImageEditor)
    const restoredFromMemory = await restoreFromMemoryStore()
    if (restoredFromMemory) {
        console.log('🏁 [ON MOUNTED] ✅ State restored from memory store')
    }


    // במצב עריכה - נתוני הקטגוריה יטענו מהתקלה ב-loadIssueData
    // במצב יצירה חדשה - טעינה מ-Store או route.query
    // אם שוחזרנו מ-imageEditorStore - דילוג על כל אתחול הקטגוריה (כבר שוחזרה)
    if (!isEditMode.value && !restoredFromMemory) {
        // איפוס המשתנה אם זו תקלה חדשה לגמרי (לא "הוסף תקלה נוספת")
        if (!isAddingAnother.value) {
            lastCategoryIssueCount.value = 0
        }

        const categorySource = reportStore.currentCategory || {
            id: route.query.categoryId,
            uuid: route.query.categoryUuid || route.query.categoryId,
            name: route.query.categoryName,
            icon: route.query.categoryIcon,
            color: route.query.categoryColor,
            number: route.query.categoryNumber
        }

        if (categorySource.uuid) {
            category_id.value = categorySource.id || ''
            category_uuid.value = categorySource.uuid
            category_name.value = categorySource.name || ''
            category_icon.value = categorySource.icon || ''
            category_number.value = categorySource.number || 1
        }
    }


    // בדיקה אם הדוח כבר נטען ב-Store (מגיעים מ-ReportManagement)
    // אם לא - טוענים אותו
    if (report_id.value) {
        const isReportInStore = reportStore.currentReport &&
            (reportStore.currentReport.uuid === report_id.value ||
                reportStore.currentReport.id == report_id.value)

        if (!isReportInStore) {
            try {
                // קריאה ל-getFullReport כדי לטעון גם את התקלות
                await reportStore.getFullReport(report_id.value)
            } catch (error) {
                console.error('Failed to load report:', error)
                // ממשיכים גם אם נכשל - התקלות עדיין יכולות להיות ב-Store
            }
        }
    }

    // במצב עריכה - טעינת נתוני התקלה
    // חשוב: מחכים ש-loadReport וגם loadIssue יסיימו לפני loadTags
    // כי category_name מוגדר בתוך loadIssueData שנקראת מ-loadIssue
    // אם שוחזרנו מ-imageEditorStore - דילוג על loadIssue (הנתונים כבר שוחזרו, loadIssueData תדרוס אותם)
    if (isEditMode.value && !restoredFromMemory) {
        await loadIssue()
    }

    // טעינת תגיות מהירות - אחרי loadIssue כדי ש-category_name יהיה מוכן
    // (במצב עריכה category_name מוגדר רק אחרי loadIssueData)
    await loadTags()

    pageLoading.value = false

    // גלילה לתמונה שנערכה בעורך — אחרי שהדף סיים לרנדר
    if (_scrollToImageUuid.value) {
        await nextTick()
        const el = document.querySelector(`.image-item[data-uuid="${_scrollToImageUuid.value}"]`)
        if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' })
        _scrollToImageUuid.value = null
    }
})

onUnmounted(() => {
    // Clear back button when leaving
    setBackButton(false, null)

    // איפוס ה-flag
    isAddingAnother.value = false

    // ניקוי currentCategory רק אם יוצאים בלי לשמור
    // (אם שמרנו תקלה והמשכנו, רוצים לשמור את הקטגוריה)
})
</script>

<style scoped>
/* Container */
.add-issue-container {
    min-height: 100vh;
    padding: 20px 15px;
    padding-bottom: calc(80px + var(--safe-area-bottom, 0px));
}

.add-issue-card {
    max-width: 900px;
    margin: 0 auto;
    padding: 48px 40px;
    background: #ffffff;
    border-radius: 16px;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
}

/* Page Header */
.page-header {
    text-align: center;
    margin-bottom: 10px;
    padding-bottom: 16px;
    border-bottom: 2px solid #f0f0f0;
}

.page-title {
    font-size: 28px;
    font-weight: 700;
    color: #333;
    margin: 0;
}

/* Issue Info Section */
.issue-info-section {
    background: #f8f9fa;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 14px;
    border: 1px solid #e0e0e0;
    display: flex;
    align-items: center;
    gap: 12px;
}

.number-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: fit-content;
    height: 35px;
    margin: auto;
    padding: 0 16px;
    background: linear-gradient(135deg, #c0de22 0%, #29b252 100%);
    color: white;
    border-radius: 10px;
    font-weight: 700;
    font-size: 20px;
    box-shadow: 0 2px 8px rgba(102, 126, 234, 0.2);
    flex-shrink: 0;
}

.category-info {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 0px;
    padding-top: 5px;
    padding-bottom: 5px;
}

.category-name {
    font-size: 20px;
    font-weight: bold;
    color: #4d4d4d;
    line-height: 1.4;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    justify-content: center;
    width: fit-content;
    margin: auto;
}

/* מצב שיוך - clickable */
.category-name.assign-mode {
    cursor: pointer;
    transition: all 0.3s ease;
    padding: 4px 8px;
    border-radius: 8px;
    background: rgba(102, 126, 234, 0.05);
    border: 1px dashed rgba(102, 126, 234, 0.3);
}

.category-name.assign-mode:hover {
    background: rgba(102, 126, 234, 0.1);
    color: #667eea;
    border-color: #667eea;
}

.issue-name {
    font-size: 15px;
    font-weight: 500;
    color: #666;
    line-height: 1.4;
}

.mode-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 12px;
    border-radius: 8px;
    font-size: 13px;
    line-height: 12px;
    font-weight: 600;
    color: white;
    flex-shrink: 0;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
    height: 40px;
    width: 80px;
}

.mode-badge.edit-mode {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
}

.mode-badge.new-mode {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
}

/* AI Section */
.ai-section {
    display: flex;
    justify-content: center;
    margin-bottom: 20px;
}

.ai-btn {
    background: var(--main-gradient);
    width: 100%;
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0.3px;
    height: 52px;
    border-radius: 10px;
    font-size: 15px;
    transition: all 0.3s ease;
}

.ai-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(102, 126, 234, 0.4);
}

/* Form Sections */
.form-section {
    margin-bottom: 13px;
    padding-bottom: 13px;
    border-bottom: 1px dashed #bdbdbd61;
}

.form-label {
    display: block;
    font-size: 14px;
    font-weight: 600;
    color: #333;
    margin-bottom: 8px;
    padding-inline-start: 1%;
    text-align: start;
}

.label-with-action {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 8px;
}

.required {
    color: #dc3545;
    font-weight: 700;
    margin-inline-start: 2px;
}

.issue-name-field :deep(.v-field) {
    background: #f8f9fa;
    border-radius: 10px;
    transition: all 0.3s ease;
}

.issue-name-field :deep(.v-field:hover) {
    border-color: #b0b0b0;
    background-color: #fff;
}

.issue-name-field :deep(.v-field--focused) {
    background-color: #fff;
    border-color: #667eea;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

.issue-name-field :deep(.v-field__input) {
    padding: 12px 16px;
    min-height: 48px;
    font-size: 14px;
}

/* Global field styles - דומה ל-ReportCreateBaseInfo */
:deep(.v-field) {
    border-radius: 10px;
    font-size: 14px;
    background-color: #f8f9fa;
    transition: all 0.3s ease;
}

:deep(.v-field:hover) {
    border-color: #b0b0b0;
    background-color: #fff;
}

:deep(.v-field--focused) {
    background-color: #fff;
    border-color: #667eea;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

:deep(.v-field__input) {
    padding: 5px 16px;
    min-height: 20px;
}

:deep(textarea.v-field__input) {
    padding: 12px 16px;
    min-height: auto;
}

.assignment-field :deep(.v-field) {
    min-height: 48px;
}

.assignment-field :deep(.v-field__input) {
    min-height: 48px;
    padding: 10px 16px;
    align-items: center;
}

.assignment-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 48px;
    gap: 8px;
    align-items: center;
}

.resend-assignment-btn {
    width: 48px;
    height: 48px;
}

/* Images Upload */
.images-upload {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
}

/* Status Checkboxes */
.status-checkboxes {
    display: flex;
    gap: 20px;
    flex-wrap: wrap;
}

.status-checkboxes :deep(.v-checkbox) {
    flex: 0 1 auto;
}

/* Defect Item with Number */
.defect-item {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 16px;
}

.defect-number-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 65px;
    height: 40px;
    padding: 0 12px;
    background: var(--main-gradient);
    color: white;
    border-radius: 10px;
    font-weight: 700;
    font-size: 14px;
    box-shadow: 0 2px 8px rgba(102, 126, 234, 0.2);
    flex-shrink: 0;
    margin-top: 8px;
}

.defect-textarea {
    flex: 1;
}

.image-item {
    background: #f8f9fa;
    border-radius: 12px;
    padding: 12px;
    border: 2px solid #e8eaf0;
    position: relative;
}

/* Wrapper is layout-transparent so images keep the parent grid layout */
.images-draggable {
    display: contents;
}

/* Drag handle for reordering illustration images */
.image-drag-handle {
    display: flex;
    align-items: center;
    justify-content: center;
    height: 26px;
    margin-bottom: 6px;
    color: #9aa2b1;
    cursor: grab;
    border-radius: 8px;
    background: #eef1f6;
    touch-action: none;
}

.image-drag-handle:active {
    cursor: grabbing;
}

.image-item.sortable-ghost {
    opacity: 0.5;
}

.image-item.sortable-chosen {
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.15);
}

.image-preview {
    width: 100%;
    height: 200px;
    object-fit: cover;
    border-radius: 8px;
}

/* Image action buttons */
.image-action-btns {
    display: flex;
    gap: 6px;
    margin-top: 12px;
    flex-wrap: wrap;
}

.image-action-btns--vertical {
    flex-direction: column;
    flex-wrap: nowrap;
}

.image-action-btns--vertical .img-action-btn {
    flex: unset;
    width: 100%;
}

.img-action-btn {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    padding: 7px 4px;
    border-radius: 10px;
    border: none;
    cursor: pointer;
    font-size: 11px;
    font-weight: 600;
    font-family: inherit;
    transition: opacity 0.15s, transform 0.15s;
    white-space: nowrap;
    overflow: hidden;
}

.img-action-btn :deep(.v-icon) {
    font-size: 15px !important;
}

.img-action-btn:active {
    transform: scale(0.96);
    opacity: 0.85;
}

/* ציור */
.img-action-btn--draw {
    background: var(--main-gradient);
    color: #fff;
}

/* כתיבה */
.img-action-btn--text {
    background: linear-gradient(135deg, #43b89c 0%, #1e8a6e 100%);
    color: #fff;
}

/* ערוך  */
.img-action-btn--edit {
    background: var(--main-gradient);
    color: #fff;
}

/* מחיקה */
.img-action-btn--delete {
    background: #fff0f0;
    color: #e53935;
    border: 1.5px solid #ffcdd2;
}

/* Badge תמונה נערכה */
.image-edited-status {
    margin-top: 12px;
}

.edited-badge {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    background: #f0fdf4;
    border: 1.5px solid #bbf7d0;
    border-radius: 8px;
    padding: 5px 10px;
    margin-bottom: 8px;
    font-size: 13px;
    font-weight: 600;
    color: #16a34a;
}

.upload-buttons.circle-style {
    display: flex;
    flex-direction: row;
    gap: 32px;
    justify-content: center;
    align-items: flex-start;
    grid-column: 1 / -1;
}

.circle-upload-btn {
    display: flex;
    flex-direction: column;
    align-items: center;
    cursor: pointer;
    background: none;
    border: none;
    outline: none;
    box-shadow: none;
    transition: transform 0.18s, box-shadow 0.18s;
    padding: 0;
    background: #f8f9fa;
    padding: 10px;
    width: 50%;
    border-radius: 15px;
}

.circle-upload-btn:active {
    transform: scale(0.97);
}

.circle-icon {
    width: 72px;
    height: 72px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 8px;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.10);
    transition: box-shadow 0.18s, transform 0.18s;
    font-size: 32px;
}

.camera-btn .circle-icon {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: #fff;
}

.gallery-btn .circle-icon {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
    color: #fff;
}

.circle-upload-btn:hover .circle-icon {
    box-shadow: 0 8px 32px rgba(102, 126, 234, 0.18);
    transform: scale(1.08) rotate(-3deg);
}

.circle-btn-text {
    font-size: 15px;
    font-weight: 600;
    color: #222;
    margin-top: 0;
    text-align: center;
    letter-spacing: 0.2px;
    text-shadow: 0 2px 4px rgba(0, 0, 0, 0.08);
}

@media (max-width: 600px) {
    .upload-buttons.circle-style {
        flex-direction: row;
        gap: 18px;
    }

    .circle-upload-btn .circle-icon {
        width: 60px;
        height: 60px;
        font-size: 26px;
    }

    .circle-btn-text {
        font-size: 14px;
    }
}

/* Drive Upload */
.drive-upload {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.drive-image-item {
    position: relative;
    display: inline-block;
    margin: 8px;
}

.drive-image-preview {
    width: 150px;
    height: 150px;
    object-fit: cover;
    border-radius: 8px;
    border: 2px solid #e8eaf0;
}

.remove-drive-btn {
    position: absolute;
    top: -8px;
    inset-inline-end: -8px;
    background: white;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.2);
}

.drive-btn {
    width: 100%;
    height: 48px;
    font-weight: 600;
    text-transform: none;
}

/* Standards */

.standards-buttons-row.iconpad-row {
    display: flex;
    gap: 18px;
    flex-wrap: wrap;
    margin-bottom: 8px;
}

.iconpad-standards-btn,
.iconpad-drive-btn {
    display: flex;
    align-items: center;
    gap: 12px;
    background: none;
    border: none;
    box-shadow: none;
    border-radius: 8px;
    padding: 0 10px;
    padding-inline-start: 0;
    font-size: 16px;
    font-weight: 500;
    min-width: 0;
    min-height: 44px;
    cursor: pointer;
    transition: color 0.18s, background 0.18s;
}

.iconpad-standards-btn:disabled,
.iconpad-drive-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.iconpad-circle {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: #f3f4f6;
    margin-inline-end: 8px;
    transition: background 0.18s;
}

.iconpad-standards-btn:hover .iconpad-circle,
.iconpad-drive-btn:hover .iconpad-circle {
    background: #e0e7ef;
}

.iconpad-label {
    font-size: 16px;
    font-weight: 500;
    color: #222;
    letter-spacing: 0.1px;
    margin-inline-start: 2px;
}

@media (max-width: 768px) {
    .standards-buttons-row.iconpad-row {
        flex-direction: column;
        gap: 10px;
    }

    .iconpad-standards-btn,
    .iconpad-drive-btn {
        width: 100%;
        justify-content: flex-start;
    }
}

.selected-standards {
    margin-top: 16px;
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.standard-item {
    position: relative;
    background: #f8f9fa;
    border-radius: 12px;
    border: 2px solid #e8eaf0;
    overflow: hidden;
    height: 150px;
}

.standard-image-full {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.delete-standard-btn {
    position: absolute;
    top: 8px;
    inset-inline-end: 8px;
    background: white !important;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.3);
}

.drive-images-display {
    margin-top: 16px;
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}

/* Cost Fields */
.cost-fields {
    margin-top: 16px;
    padding: 20px;
    background: #f8f9fa;
    border-radius: 12px;
}

.total-cost {
    margin-top: 16px;
    padding: 12px;
    background: white;
    border-radius: 8px;
    text-align: center;
    font-size: 18px;
    color: #333;
}

/* Action Buttons */
.action-buttons {
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    display: flex;
    flex-direction: row;
    gap: 12px;
    padding: 12px 16px;
    margin: 0;
    z-index: 1001;
    background: white;
    box-shadow: 0 -4px 16px rgba(0, 0, 0, 0.1);
}

/* Saving Progress */
.saving-progress {
    width: 100%;
    padding: 16px 24px;
}

.saving-text {
    text-align: center;
    font-size: 16px;
    font-weight: 500;
    color: #1976d2;
    margin-top: 8px;
}

.action-buttons .v-btn {
    flex: 1;
    min-width: 0;
    font-weight: 600;
    text-transform: none;
    letter-spacing: 0.3px;
    height: 52px;
    border-radius: 12px;
    font-size: 17px;
    transition: all 0.2s ease;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
    white-space: normal;
    word-wrap: break-word;
    overflow-wrap: break-word;
    line-height: 1.3;
    padding: 8px 12px;
}

.action-buttons .v-btn :deep(.v-btn__content) {
    white-space: normal;
    word-wrap: break-word;
    overflow-wrap: break-word;
    line-height: 1.3;
}

.save-same-btn {
    background: linear-gradient(135deg, #00BCD4 0%, #0097A7 100%);
}

.save-same-btn:active {
    opacity: 0.85;
}

.save-btn {
    background: var(--main-gradient);
}

.save-btn:active {
    opacity: 0.85;
}

/* Dialog - legacy title used by category dialog */
.dialog-title {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 20px;
    font-weight: 600;
    padding: 20px 24px;
    border-bottom: 2px solid #f0f0f0;
}

.dialog-text {
    padding: 24px;
    font-size: 15px;
    line-height: 1.6;
    text-align: center;
}

/* Standards Dialog - custom overlay */
.std-dialog-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 1000;
}

.std-dialog {
    background: white;
    border-radius: 16px;
    padding: 24px;
    width: calc(100% - 32px);
    max-width: 680px;
    max-height: 90vh;
    display: flex;
    flex-direction: column;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.2);
}

.std-dialog-title {
    font-size: 20px;
    font-weight: bold;
    margin-bottom: 20px;
    text-align: center;
    color: #333;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    flex-shrink: 0;
}

.std-dialog-title-icon {
    font-size: 22px;
}

.standards-dialog-content {
    flex: 1;
    overflow-y: auto;
    margin-bottom: 16px;
    padding-inline-end: 15px;
}

.dialog-subtitle {
    font-size: 16px;
    font-weight: 600;
    color: #333;
    margin-bottom: 14px;
}

/* Search box */
.std-search-box {
    display: flex;
    align-items: center;
    border: 1px solid #ddd;
    border-radius: 8px;
    padding: 0 12px;
    margin-bottom: 16px;
    background: #fafafa;
}

.std-search-icon {
    font-size: 16px;
    margin-inline-end: 8px;
    flex-shrink: 0;
    color: #888;
}

.std-search-input {
    flex: 1;
    border: none;
    background: transparent;
    padding: 10px 0;
    font-size: 15px;
    font-family: inherit;
    outline: none;
    color: #333;
}

.std-search-input::placeholder {
    color: #aaa;
}

/* Back button */
.std-back-btn {
    background: #f5f5f5;
    border: none;
    padding: 8px 16px;
    border-radius: 8px;
    font-size: 14px;
    font-family: inherit;
    cursor: pointer;
    color: #555;
    margin-bottom: 14px;
    transition: background 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.std-back-btn:hover {
    background: #e0e0e0;
}

.standard-categories,
.standard-subcategories {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 12px;
}

.standard-category-card,
.standard-sub-card {
    position: relative;
    padding: 16px;
    text-align: center;
    cursor: pointer;
    transition: all 0.2s ease;
    border: 2px solid #e8eaf0;
    border-radius: 10px;
    background: white;
}

.standard-category-card:hover,
.standard-sub-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 6px 14px rgba(0, 0, 0, 0.1);
    border-color: #1976d2;
}

.standard-category-card h4,
.standard-sub-card h4 {
    font-size: 14px;
    font-weight: 600;
    color: #333;
    margin: 0;
    text-align: justify;
}

.standard-sub-card:has(.standard-preview-btn) {
    padding-inline-end: 52px;
}

.standard-preview-btn {
    position: absolute;
    inset-inline-end: 10px;
    top: 50%;
    transform: translateY(-50%);
    width: 36px;
    height: 36px;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 1px solid #d8dee8;
    border-radius: 50%;
    background: #f5f7fa;
    color: #344054;
    cursor: pointer;
    transition: background 0.2s ease, color 0.2s ease, border-color 0.2s ease;
}

.standard-preview-btn:hover,
.standard-preview-btn:focus-visible {
    background: #e8f0fe;
    color: #1976d2;
    border-color: #1976d2;
    outline: none;
}

.standard-preview-body {
    min-height: 220px;
    padding: 16px;
    background: #f7f8fa;
}

.modern-dialog-card {
    border-radius: 20px !important;
    overflow: hidden;
}

.modern-dialog-header {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 18px 24px;
    border-bottom: 1px solid #f0f2f5;
}

.modern-dialog-icon-wrap {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.icon-primary {
    background: var(--main-gradient);
}

.modern-dialog-title {
    min-width: 0;
    margin: 0;
    color: #222;
    font-size: 17px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.standard-sub-image {
    width: 100%;
    height: 100px;
    object-fit: cover;
    border-radius: 8px;
    margin-bottom: 8px;
}

.no-results {
    text-align: center;
    padding: 32px;
    color: #999;
    font-size: 14px;
}

.std-dialog-actions {
    display: flex;
    justify-content: center;
    flex-shrink: 0;
}

/* ==============================
   Skeleton Page Loader
   ============================== */
@keyframes shimmer {
    0% {
        background-position: -600px 0;
    }

    100% {
        background-position: 600px 0;
    }
}

.skeleton-page {
    max-width: 900px;
    margin: 0 auto;
    padding: 48px 40px;
    background: #ffffff;
    border-radius: 16px;
}

.skel-shine {
    background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
    background-size: 600px 100%;
    animation: shimmer 1.4s infinite linear;
    border-radius: 6px;
}

/* Header */
.skel-header-section {
    display: flex;
    align-items: center;
    gap: 14px;
    background: #f8f9fa;
    border: 1px solid #e0e0e0;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 14px;
}

.skel-badge {
    width: 80px;
    height: 35px;
    border-radius: 10px;
    flex-shrink: 0;
}

.skel-header-text {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
}

.skel-line {
    display: block;
}

/* AI button */
.skel-ai-row {
    display: flex;
    justify-content: center;
    margin-bottom: 24px;
}

.skel-ai-btn {
    width: 180px;
    height: 44px;
    border-radius: 8px;
}

/* Section */
.skel-section {
    margin-bottom: 20px;
}

.skel-label {
    width: 90px;
    height: 13px;
    border-radius: 4px;
    margin-bottom: 10px;
}

.skel-input {
    width: 100%;
    height: 44px;
    border-radius: 8px;
}

/* Chips */
.skel-chip {
    width: 80px;
    height: 32px;
    border-radius: 16px;
}

/* Images */
.skel-images-row {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}

.skel-image-card {
    width: 90px;
    height: 90px;
    border-radius: 10px;
}

.skel-image-add {
    width: 90px;
    height: 90px;
    border-radius: 10px;
    opacity: 0.5;
}

/* Icon buttons (standards) */
.skel-icon-btn {
    width: 80px;
    height: 72px;
    border-radius: 10px;
}

/* Radio */
.skel-radio {
    width: 90px;
    height: 24px;
    border-radius: 12px;
}

/* Action buttons */
.skel-actions-row {
    display: flex;
    gap: 12px;
    justify-content: center;
    margin-top: 28px;
}

.skel-save-btn {
    width: 160px;
    height: 44px;
    border-radius: 8px;
}

@media (max-width: 600px) {
    .skeleton-page {
        padding: 24px 16px;
    }

    .skel-save-btn {
        width: 130px;
    }
}

.standards-loading {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 48px 0;
}

/* Category Dialog */
.category-dialog-content {
    padding: 20px;
}

.categories-list {
    max-height: 400px;
    overflow-y: auto;
}

.category-card {
    cursor: pointer;
    transition: all 0.2s ease;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
}

.category-card:hover {
    border-color: var(--primary-color);
    transform: translateX(-4px);
    box-shadow: 0 2px 8px rgba(102, 126, 234, 0.2);
}

.category-card-content {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px;
}

.category-card-content h4 {
    margin: 0;
    font-size: 16px;
    font-weight: 600;
    color: #333;
}

/* Responsive */
@media (max-width: 768px) {
    .add-issue-card {
        padding: 32px 20px;
    }

    .page-title {
        font-size: 24px;
    }

    .issue-info-section {
        padding: 5px;
    }

    .images-upload {
        grid-template-columns: repeat(2, 1fr);
        gap: 12px;
    }

    .image-preview {
        height: 150px;
    }

    .action-buttons {
        flex-direction: row;
        gap: 8px;
    }

    .action-buttons .v-btn {
        flex: 1;
        height: 55px;
        font-size: 16px;
        white-space: normal;
        word-wrap: break-word;
        overflow-wrap: break-word;
        line-height: 1.2;
        padding: 6px 8px;
    }

    .action-buttons .v-btn :deep(.v-btn__content) {
        white-space: normal;
        line-height: 1.2;
    }
}

@media (max-width: 480px) {
    .add-issue-card {
        padding: 24px 16px;
    }

    .page-title {
        font-size: 22px;
    }

    .issue-info-section {
        padding: 5px;
    }

    .images-upload {
        grid-template-columns: repeat(2, 1fr);
    }

    .image-preview {
        height: 65px;
    }

    .number-badge {
        min-width: 60px;
        height: 50px;
        font-size: 16px;
    }

    .defect-number-badge {
        min-width: 55px;
        height: 36px;
        font-size: 13px;
    }
}

/* Tags Container */
.tags-scroll-wrapper {
    position: relative;
    margin-top: -8px;
}

.tags-scroll-wrapper::before,
.tags-scroll-wrapper::after {
    content: '';
    position: absolute;
    top: 0;
    bottom: 0;
    width: 40px;
    pointer-events: none;
    z-index: 1;
    transition: opacity 0.3s ease;
}

.tags-scroll-wrapper::before {
    left: 0;
    background: linear-gradient(to right, rgba(255, 255, 255, 0.95), transparent);
}

/* .tags-scroll-wrapper::after {
    right: 0;
    background: linear-gradient(to left, rgba(255, 255, 255, 0.95), transparent);
} */

.tags-container {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    padding: 8px 0;
}

.tag-chip {
    cursor: pointer;
    transition: all 0.2s ease;
    flex-shrink: 0;
    white-space: nowrap;
}

/* .tag-chip:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
} */

.tag-chip:active {
    transform: translateY(0);
}
</style>

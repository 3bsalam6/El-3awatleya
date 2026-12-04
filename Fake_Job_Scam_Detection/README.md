# Fake Job & Scam Detection — Linear SVM

This package provides inference code for backend integration. The model is trained in
the notebook; the backend loads the exported artifacts and calls `predict_job()`.

## Files

```text
Fake_Job_Detection_Model/
├── model/
│   ├── svm_model.pkl
│   ├── text_vectorizers.pkl
│   ├── categorical_encoder.pkl
│   ├── numerical_scaler.pkl
│   └── model_config.pkl
├── predict.py
├── requirements.txt
└── README.md
```

Copy the five `.pkl` files from the notebook's `fake_job_model` folder into `model/`.
The ZIP currently contains a placeholder in that folder; it does not contain your
locally saved trained model files.

## Setup

Install dependencies in the backend's Python environment:

```bash
pip install -r requirements.txt
```

Use Python and scikit-learn versions compatible with the environment that created
the `.pkl` files.

## Input fields

Pass a dictionary containing all these original fields (use `None` for missing values):

- Text: `title`, `company_profile`, `description`, `requirements`, `benefits`
- Categorical: `location`, `department`, `employment_type`, `required_experience`,
  `required_education`, `industry`, `function`
- Salary: `salary_range`
- Binary: `telecommuting`, `has_company_logo`, `has_questions`

Do not pass `job_id` or `fraudulent`. Do not pre-encode or scale the values;
`predict.py` applies the saved preprocessing.

## Example

```python
from predict import predict_job

job = {
    "title": "Customer Support Representative",
    "company_profile": "A company providing customer support services.",
    "description": "We are hiring a customer support representative.",
    "requirements": "Good communication skills.",
    "benefits": None,
    "location": "Cairo, Egypt",
    "department": None,
    "employment_type": "Full-time",
    "required_experience": "Entry level",
    "required_education": None,
    "industry": "Information Technology",
    "function": "Customer Service",
    "salary_range": None,
    "telecommuting": 0,
    "has_company_logo": 1,
    "has_questions": 0
}

print(predict_job(job))
```

Example output format only (values are illustrative):

```python
{
    "prediction": "Genuine",
    "decision_score": -0.42,
    "threshold": -0.25
}
```

The decision score is not a probability. The model predicts `Fraudulent` when the
score is greater than or equal to the selected threshold (`-0.25`).

## Integration notes

- The backend should send the original input fields, not transformed features.
- Keep all five `.pkl` artifacts together in `model/`.
- The notebook's full test-set metrics are the model evaluation. The 10-row
  prediction check is only a small functional test, not overall model accuracy.
